<?php

use GuzzleHttp\Exception\BadResponseException;

class PluginLibresignHook extends CommonDBTM
{
    public static function itemUpdate(TicketValidation $ticket)
    {
        if (!in_array('comment_submission', $ticket->updates, true)) {
            return;
        }

        try {
            $iterator = self::getSignRequests([
                'ticket_id' => $ticket->input['tickets_id'] ?? $ticket->fields['tickets_id'],
                'user_id' => self::getValidatorUserId($ticket)
            ]);
            if (!count($iterator)) {
                throw new Exception(t_libresign('No signer found'));
            }
            $row = $iterator->current();
            $signer['email'] = $row['email'];
            foreach ($ticket->updates as $field) {
                switch ($field) {
                    case 'comment_submission':
                        $signer['description'] = $ticket->input[$field];
                        break;
                }
            }
            if (count($signer) > 1) {
                self::requestUpdateSigner(
                    $row['file_uuid'],
                    $signer
                );
            }
        } catch (\Exception $e) {
            Session::addMessageAfterRedirect(
                sprintf(
                    t_libresign('Failure on send update sign in LibreSign. Error: %s.'),
                    $e->getMessage()
                ),
                false,
                ERROR
            );
            return;
        }
    }

    private static function requestUpdateSigner(string $uuid, array $signer)
    {
        include_once(Plugin::getPhpDir('libresign') . '/inc/config.class.php');
        $config = new PluginLibresignConfig();
        $config->getFromDB(1);

        include_once(Plugin::getPhpDir('libresign') . '/inc/httpclient.class.php');
        $client = new PluginLibresignHttpclient();
        $client->request('PATCH', $config->fields['nextcloud_url'], [
            'json' => [
                'uuid' => $uuid,
                'users' => [
                    $signer
                ]
            ],
            'auth' => [$config->fields['username'], $config->fields['password']]
        ]);
    }

    public static function preItemPurge(TicketValidation $ticket)
    {
        try {
            $iterator = self::getSignRequests([
                'ticket_id' => $ticket->fields['tickets_id'],
                'user_id' => self::getValidatorUserId($ticket)
            ]);
            if (!count($iterator)) {
                throw new Exception(t_libresign('No signer found'));
            }
            $row = $iterator->current();
            self::requestDeleteSigner($row['file_uuid'], $row['email']);
            self::deleteRelation($row['file_uuid'], $ticket);
        } catch (\Exception $e) {
            $ticket->input = false;
            Session::addMessageAfterRedirect(
                sprintf(
                    t_libresign('Failure on send delete sign in LibreSign. Error: %s.'),
                    $e->getMessage()
                ),
                false,
                ERROR
            );
            return;
        }
    }

    private static function requestDeleteSigner(string $uuid, string $email)
    {
        include_once(Plugin::getPhpDir('libresign') . '/inc/config.class.php');
        $config = new PluginLibresignConfig();
        $config->getFromDB(1);

        include_once(Plugin::getPhpDir('libresign') . '/inc/httpclient.class.php');
        $client = new PluginLibresignHttpclient();
        try {
            $client->delete($config->fields['nextcloud_url'] . '/signature', [
                'json' => [
                    'uuid' => $uuid,
                    'users' => [
                        ['email' => $email]
                    ]
                ],
                'auth' => [$config->fields['username'], $config->fields['password']]
            ]);
        } catch (BadResponseException $e) {
            $return = $e->getResponse()->getBody()->getContents();
            $json = json_decode($return);
            if ($json && $json->message) {
                throw new Exception(t_libresign($json->message));
            }
            throw new Exception($return);
        }
    }

    private static function getSignRequests($filter)
    {
        global $DB;
        return $DB->request([
            'SELECT' => [
                'file.file_uuid',
                'file.user_id',
                'file.response_date',
                'file.documents_id',
                UserEmail::getTable() . '.email'
            ],
            'FROM' => 'glpi_plugin_libresign_files AS file',
            'INNER JOIN' => [
                UserEmail::getTable() => [
                    'ON' => [
                        'file' => 'user_id',
                        UserEmail::getTable() => 'users_id'
                    ]
                ]
            ],
            'WHERE' => $filter
        ]);
    }

    public static function preItemAdd(TicketValidation $ticket)
    {
        try {
            if (strpos($_SERVER['REQUEST_URI'], 'ticketvalidation.form.php') === false) {
                return;
            }
            $validatorUserId = self::getValidatorUserId($ticket);
            if (!$validatorUserId) {
                throw new Exception(t_libresign('LibreSign only supports validations assigned to a user.'));
            }
            $user = new User();
            if (!$user->getFromDB($validatorUserId)) {
                throw new Exception(t_libresign('The selected validation user was not found.'));
            }
            $email = self::getUserEmail($user);

            include_once(Plugin::getPhpDir('libresign') . '/inc/config.class.php');
            $config = new PluginLibresignConfig();
            $config->getFromDB(1);
            $displayName = self::getDisplayName($config, $user);
            $options = [
                'name' => t_libresign($config->fields['default_filename'] ?: 'Accept'),
                'users' => [
                    [
                        'display_name' => $displayName,
                        'email' => $email,
                        'description' => $ticket->input['comment_submission'] ?: $config->fields['default_request_comment']
                    ]
                ],
                'callback' => self::getCallbackUrl($config)
            ];
            $iterator = self::getSignRequests([
                'ticket_id' => $ticket->input['tickets_id']
            ]);
            if (count($iterator)) {
                foreach ($iterator as $row) {
                    if ($row['response_date'] || $row['documents_id']) {
                        throw new Exception(t_libresign(
                            'File already signed by %s, impossible to add another subscriber. ' .
                            'Delete all signers, the signed file and request new signatures.'
                        ));
                    }
                    if ((int) $row['user_id'] === $validatorUserId) {
                        throw new Exception(sprintf(
                            t_libresign('Signature already requested for %s'),
                            $displayName
                        ));
                    }
                }
                $options['uuid'] = $row['file_uuid'];
                $method = 'PATCH';
            } else {
                $method = 'POST';
                $options['file'] = [
                    'base64' => base64_encode(self::getPdf($ticket))
                ];
            }
            $uuid = self::requestSign($method, $config, $options);
            self::insertRelation($uuid, $ticket);
        } catch (\Exception $e) {
            $ticket->input = false;
            Session::addMessageAfterRedirect(
                sprintf(
                    t_libresign('Failure on send file to sign in LibreSign. Error: %s.'),
                    $e->getMessage()
                ),
                false,
                ERROR
            );
             return;
        }
    }

    private static function getUserEmail(User $user)
    {
        $email = $user->getDefaultEmail();
        if (!$email) {
            throw new Exception(sprintf(
                t_libresign('The selected user (%s) has no valid email address. The request has not been created.'),
                $user->getField('name')
            ));
        }
        return $email;
    }

    private static function getDisplayName(PluginLibresignConfig $config, User $user)
    {
        $displayName = $user->getField($config->fields['default_display_name']);
        if (!$displayName) {
            throw new Exception(sprintf(
                t_libresign('The selected user (%s) has no valid %s. The request has not been created, without %s.'),
                $user->getField('name'),
                $config->fields['default_display_name'],
                $config->fields['default_display_name']
            ));
        }
        return $displayName;
    }

    private static function requestSign(string $method, PluginLibresignConfig $config, array $options)
    {
        include_once(Plugin::getPhpDir('libresign') . '/inc/httpclient.class.php');
        $client = new PluginLibresignHttpclient();
        $response = $client->request($method, $config->fields['nextcloud_url'], [
            'json' => $options,
            'auth' => [$config->fields['username'], $config->fields['password']]
        ]);
        $json = $response->getBody()->getContents();
        if (!$json) {
            throw new \Exception('Invalid response from LibreSign');
        }
        $json = json_decode($json);
        if (!$json) {
            throw new \Exception('Invalid JSON from LibreSign');
        }
        return $json->data->uuid;
    }

    private static function getCallbackUrl(PluginLibresignConfig $config)
    {
        $callback = Plugin::getWebDir('libresign', true, true) . '/front/apirest.php';
        $token = $config->fields['callback_token'] ?? '';
        if ($token === '') {
            throw new Exception(t_libresign('The callback token is empty. Reinstall or re-save the plugin configuration.'));
        }
        return $callback . '?token=' . rawurlencode($token);
    }

    private static function insertRelation(string $uuid, TicketValidation $ticket)
    {
        global $DB;
        $DB->insert('glpi_plugin_libresign_files', [
            'file_uuid' => $uuid,
            'user_id' => self::getValidatorUserId($ticket),
            'ticket_id' => $ticket->input['tickets_id'],
            'request_date' => date('Y-m-d H:i:s')
        ]);
    }

    private static function deleteRelation(string $uuid, TicketValidation $ticket)
    {
        global $DB;

        $userId = self::getValidatorUserId($ticket);
        $ticketId = $ticket->input['tickets_id'] ?? $ticket->fields['tickets_id'] ?? null;

        $DB->delete('glpi_plugin_libresign_files', [
            'file_uuid' => $uuid,
            'user_id' => $userId,
            'ticket_id' => $ticketId
        ]);
    }

    private static function getValidatorUserId(TicketValidation $ticket): int
    {
        $targetType = $ticket->input['itemtype_target']
            ?? $ticket->fields['itemtype_target']
            ?? null;
        $targetId = (int) (
            $ticket->input['items_id_target']
            ?? $ticket->fields['items_id_target']
            ?? 0
        );
        if ($targetType === User::class && $targetId > 0) {
            return $targetId;
        }

        return (int) (
            $ticket->input['users_id_validate']
            ?? $ticket->fields['users_id_validate']
            ?? 0
        );
    }

    private static function getPdf(TicketValidation $ticketValidation)
    {
        global $PLUGIN_HOOKS;

        if (!isset($PLUGIN_HOOKS['plugin_pdf']['Ticket'])) {
            throw new Exception(t_libresign('The GLPI PDF plugin is required to generate the document to sign.'));
        }

        $ticket = new Ticket();
        $pdf = new $PLUGIN_HOOKS['plugin_pdf']['Ticket']($ticket);
        return $pdf->generatePDF([$ticketValidation->input['tickets_id']], ['Ticket$main'], 0, false);
    }
}
