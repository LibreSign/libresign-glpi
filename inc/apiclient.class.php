<?php

use Glpi\Api\APIRest;

class LibresignAPIClient extends APIRest
{
    /** @var array<int, array<string, mixed>> */
    private array $signers = [];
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
        $iterator = $this->getSigners($uuid);
        if (!count($iterator)) {
            return;
        }
        $signer = reset($iterator);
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
        $documentId = $doc->add([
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

        $this->markRequestAsSigned($uuid);
        $this->saveValidation();
    }

    private function markRequestAsSigned(string $uuid)
    {
        global $DB;

        $DB->update('glpi_plugin_libresign_files', [
            'response_date' => date('Y-m-d H:i:s')
        ], [
            'file_uuid' => $uuid
        ]);
    }

    private function saveValidation()
    {
        foreach ($this->signers as $signer) {
            $validation = new TicketValidation();
            $updated = $validation->update([
                'id' => $signer['validation_id'],
                'users_id_validate' => $signer['user_id'],
                'comment_validation' => $this->config->fields['default_accept_comment'],
                'validation_date' => date('Y-m-d H:i:s'),
                'status' => CommonITILValidation::ACCEPTED
            ]);
            if (!$updated) {
                throw new RuntimeException(t_libresign('Unable to accept the ticket validation.'));
            }
        }
    }

    private function getSigners($uuid)
    {
        global $DB;

        $validationTable = TicketValidation::getTable();
        $relations = $DB->request([
            'SELECT' => ['ticket_id', 'user_id', 'response_date'],
            'FROM' => 'glpi_plugin_libresign_files',
            'WHERE' => ['file_uuid' => $uuid]
        ]);

        $this->signers = [];
        $hasRelation = false;
        $hasPendingRelation = false;
        foreach ($relations as $relation) {
            $hasRelation = true;
            if ($relation['response_date'] !== null) {
                continue;
            }
            $hasPendingRelation = true;
            $validations = $DB->request([
                'SELECT' => [
                    'id AS validation_id',
                    'tickets_id AS ticket_id',
                    'users_id_validate AS user_id'
                ],
                'FROM' => $validationTable,
                'WHERE' => [
                    'tickets_id' => $relation['ticket_id'],
                    'users_id_validate' => $relation['user_id']
                ]
            ]);
            foreach ($validations as $validation) {
                $this->signers[] = $validation;
            }
        }

        if ($hasRelation && !$hasPendingRelation) {
            return [];
        }
        if (!count($this->signers)) {
            $this->returnError('Invalid UUID');
            return [];
        }
        return $this->signers;
    }
}
