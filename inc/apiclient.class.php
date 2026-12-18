<?php

use Glpi\Api\APIRest;

class LibresignAPIClient extends APIRest
{
    /** @var array<int, array<string, mixed>> */
    private array $signers = [];
    private ?int $documentId = null;
    /** @var PluginLibresignConfig */
    private $config;

    public function initApi()
    {
        global $CFG_GLPI;
        $CFG_GLPI['enable_api'] = true;
        parent::initApi();

        include_once(Plugin::getPhpDir('libresign') . '/inc/config.class.php');
        $this->config = new PluginLibresignConfig();
        $this->config->getFromDB(1);

        $systemUser = new User();
        $systemUserId = (int) $this->config->fields['system_user_id'];
        if (!$systemUserId || !$systemUser->getFromDB($systemUserId) || !$systemUser->fields['is_active']) {
            throw new RuntimeException(t_libresign('The configured system user is invalid or inactive.'));
        }

        $_SESSION['glpiID'] = $systemUserId;
        $_SESSION['glpidefault_entity'] = $systemUser->fields['entities_id'];
        $_SESSION['glpi_use_mode'] = $systemUser->fields['use_mode'];
        $_SESSION['glpiname'] = 'apirest-libresign';

        Session::initEntityProfiles($systemUserId);
        $profileId = array_key_first($_SESSION['glpiprofiles']);
        if ($profileId === null) {
            throw new RuntimeException(t_libresign('The configured system user has no GLPI profile.'));
        }
        Session::changeProfile($profileId);
    }

    public function saveSignedFile(string $uuid)
    {
        global $DB;

        $lockName = 'libresign:' . substr(hash('sha256', $uuid), 0, 40);
        if (!$DB->getLock($lockName)) {
            throw new RuntimeException(t_libresign('Another callback for this signature request is already being processed.'));
        }

        try {
            $this->processSignedFile($uuid);
        } finally {
            $DB->releaseLock($lockName);
        }
    }

    private function processSignedFile(string $uuid): void
    {
        global $DB;

        $iterator = $this->getSigners($uuid);
        if (!count($iterator)) {
            return;
        }
        $signer = reset($iterator);
        if ($this->documentId === null) {
            $uploadPrefix = substr(bin2hex(random_bytes(12)), 0, 23);
            $_FILES['file']['name'] = $uploadPrefix . $_FILES['file']['name'];
            $response = GLPIUploadHandler::uploadFiles([
                'name' => 'file',
                'print_response' => false
            ]);
            $uploadedFile = $response['file'][0] ?? null;
            if (!$uploadedFile || isset($uploadedFile->error)) {
                throw new RuntimeException(
                    $uploadedFile->error ?? t_libresign('Unable to store the signed document upload.')
                );
            }

            $doc = new Document();
            $documentId = 0;
            $DB->beginTransaction();
            try {
                $documentId = (int) $doc->add([
                    'itemtype' => Ticket::class,
                    'items_id' => $signer['ticket_id'],
                    'tickets_id' => $signer['ticket_id'],
                    '_filename' => [$uploadedFile->name],
                    '_prefix_filename' => [$uploadedFile->prefix],
                    '_tag_filename' => [Rule::getUuid()],
                    'mime' => 'application/pdf',
                    'comment' => $this->config->fields['default_accept_comment'],
                    '_only_if_upload_succeed' => true
                ]);
                if (!$documentId) {
                    throw new RuntimeException(t_libresign('Unable to attach the signed document to the ticket.'));
                }
                $this->storeDocumentId($uuid, $documentId);
                $DB->commit();
            } catch (Throwable $e) {
                try {
                    if ($documentId) {
                        $doc->delete(['id' => $documentId], true);
                    }
                } finally {
                    $DB->rollBack();
                }
                throw $e;
            }
            $this->documentId = $documentId;
        }

        $this->saveValidation();
        $this->markRequestAsSigned($uuid);
    }

    private function storeDocumentId(string $uuid, int $documentId): void
    {
        global $DB;

        if (!$DB->update('glpi_plugin_libresign_files', [
            'documents_id' => $documentId
        ], [
            'file_uuid' => $uuid
        ])) {
            throw new RuntimeException(t_libresign('Unable to save the signed document reference.'));
        }
    }

    private function markRequestAsSigned(string $uuid)
    {
        global $DB;

        if (!$DB->update('glpi_plugin_libresign_files', [
            'response_date' => date('Y-m-d H:i:s')
        ], [
            'file_uuid' => $uuid
        ])) {
            throw new RuntimeException(t_libresign('Unable to mark the signature request as completed.'));
        }
    }

    private function saveValidation(): void
    {
        foreach ($this->signers as $signer) {
            if ((int) $signer['status'] === CommonITILValidation::ACCEPTED) {
                continue;
            }
            $this->saveValidationAsSigner($signer);
        }
    }

    /** @param array<string, mixed> $signer */
    private function saveValidationAsSigner(array $signer): void
    {
        global $DB;

        $originalSession = $_SESSION;
        try {
            $this->initializeUserSession((int) $signer['user_id']);
            $validation = new TicketValidation();
            $updated = $validation->update([
                'id' => $signer['validation_id'],
                'users_id_validate' => $signer['user_id'],
                'comment_validation' => $this->config->fields['default_accept_comment'],
                'validation_date' => date('Y-m-d H:i:s'),
                'status' => CommonITILValidation::ACCEPTED
            ]);
            $persisted = $DB->request([
                'SELECT' => ['status'],
                'FROM' => TicketValidation::getTable(),
                'WHERE' => ['id' => $signer['validation_id']]
            ])->current();
            if (!$updated || (int) ($persisted['status'] ?? 0) !== CommonITILValidation::ACCEPTED) {
                throw new RuntimeException(t_libresign('Unable to accept the ticket validation.'));
            }
        } finally {
            $_SESSION = $originalSession;
        }
    }

    private function initializeUserSession(int $userId): void
    {
        $user = new User();
        if (!$user->getFromDB($userId) || !$user->fields['is_active']) {
            throw new RuntimeException(t_libresign('The signature request user is invalid or inactive.'));
        }

        $_SESSION['glpiID'] = $userId;
        $_SESSION['glpidefault_entity'] = $user->fields['entities_id'];
        $_SESSION['glpi_use_mode'] = $user->fields['use_mode'];
        $_SESSION['glpiname'] = 'apirest-libresign-signer';
        Session::initEntityProfiles($userId);
        $profileId = array_key_first($_SESSION['glpiprofiles']);
        if ($profileId === null) {
            throw new RuntimeException(t_libresign('The signature request user has no GLPI profile.'));
        }
        Session::changeProfile($profileId);
    }

    private function getSigners($uuid)
    {
        global $DB;

        $validationTable = TicketValidation::getTable();
        $relations = $DB->request([
            'SELECT' => ['ticket_id', 'user_id', 'response_date', 'documents_id'],
            'FROM' => 'glpi_plugin_libresign_files',
            'WHERE' => ['file_uuid' => $uuid]
        ]);

        $this->signers = [];
        $this->documentId = null;
        $hasRelation = false;
        $isComplete = true;
        foreach ($relations as $relation) {
            $hasRelation = true;
            if ($relation['response_date'] === null) {
                $isComplete = false;
            }
            if ($relation['documents_id'] !== null) {
                $relationDocumentId = (int) $relation['documents_id'];
                if (!$this->isStoredDocumentValid($relationDocumentId, (int) $relation['ticket_id'])) {
                    $DB->update('glpi_plugin_libresign_files', [
                        'documents_id' => null,
                        'response_date' => null
                    ], [
                        'file_uuid' => $uuid
                    ]);
                    $this->documentId = null;
                    $isComplete = false;
                } else {
                    if ($this->documentId !== null && $this->documentId !== $relationDocumentId) {
                        throw new RuntimeException(t_libresign('Inconsistent signed document references for this UUID.'));
                    }
                    $this->documentId = $relationDocumentId;
                }
            }
            $validations = $DB->request([
                'SELECT' => [
                    'id AS validation_id',
                    'tickets_id AS ticket_id',
                    'items_id_target AS user_id',
                    'status'
                ],
                'FROM' => $validationTable,
                'WHERE' => [
                    'tickets_id' => $relation['ticket_id'],
                    'itemtype_target' => User::class,
                    'items_id_target' => $relation['user_id']
                ]
            ]);
            foreach ($validations as $validation) {
                if ((int) $validation['status'] !== CommonITILValidation::ACCEPTED) {
                    $isComplete = false;
                }
                $this->signers[] = $validation;
            }
        }

        if ($hasRelation && $isComplete) {
            return [];
        }
        if (!count($this->signers)) {
            $this->returnError('Invalid UUID');
            return [];
        }
        return $this->signers;
    }

    private function isStoredDocumentValid(int $documentId, int $ticketId): bool
    {
        global $DB;

        $document = new Document();
        if (!$document->getFromDB($documentId)) {
            return false;
        }

        $links = $DB->request([
            'COUNT' => 'count',
            'FROM' => Document_Item::getTable(),
            'WHERE' => [
                'documents_id' => $documentId,
                'itemtype' => Ticket::class,
                'items_id' => $ticketId
            ]
        ])->current();

        return (int) ($links['count'] ?? 0) > 0;
    }
}
