<?php

use GuzzleHttp\Exception\RequestException;

class PluginLibresignConfig extends CommonDBTM
{
    private static $_instance = null;
    public static string $rightname = 'config';

    public static function canCreate(): bool
    {
        return Session::haveRight('config', UPDATE);
    }

    public static function canView() : bool
    {
        return Session::haveRight('config', READ);
    }

    public function update(array $input, $history = 1, $options = [])
    {
        include_once(Plugin::getPhpDir('libresign') . '/inc/httpclient.class.php');
        $client = new PluginLibresignHttpclient();
        try {
            $url = str_replace('/register', '/me', $input['nextcloud_url']);
            $response = $client->request('GET', $url, [
                'auth' => [$input['username'], $input['password']]
            ]);
            $json = $response->getBody()->getContents();
            if (!$json) {
                throw new \Exception(t_libresign('Invalid settings'));
            }
        } catch (RequestException $th) {
            if ($th->getResponse()) {
                $message = $th->getResponse()->getBody()->getContents();
                if (preg_match('/<h2>(?<error>.*)<\/h2>/', $message, $matches)) {
                    $message = $matches['error'];
                }
                if (json_decode($message)) {
                    $message = json_decode($message)->message;
                }
            }
            if (!$message) {
                $message = $th->getMessage();
            }
            Session::addMessageAfterRedirect(
                t_libresign($message),
                false,
                ERROR
            );
            return;
        }
        parent::update($input, $history, $options);
    }

   /**
    * Singleton for the unique config record
    */
    public static function getInstance()
    {

        if (!isset(self::$_instance)) {
            self::$_instance = new self();
            if (!self::$_instance->getFromDB(1)) {
                self::$_instance->getEmpty();
            }
        }
        return self::$_instance;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {

        if (!$withtemplate) {
            if ($item->getType() == 'Config') {
                return t_libresign('Libresign');
            }
        }
        return '';
    }

    public function showConfigForm()
    {
        $config = self::getInstance();

        $config->showFormHeader();

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='nextcloud_url'>" . t_libresign('URL of the API') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='nextcloud_url' id='nextcloud_url' size='80' value='" . $config->fields["nextcloud_url"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='username'>" . t_libresign('Username') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='username' id='username' size='80' value='" . $config->fields["username"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='password'>" . t_libresign('Password') . "</label></td>";
        echo "<td colspan='3'><input type='password' name='password' id='password' size='80' value='" . $config->fields["password"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='callback_token'>" . t_libresign('Callback token') . "</label></td>";
        echo "<td colspan='3'><input type='text' readonly name='callback_token' id='callback_token' size='80' value='" . $config->fields["callback_token"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='default_display_name'>" . t_libresign('Default display name field') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='default_display_name' id='default_display_name' size='80' value='" . $config->fields["default_display_name"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='default_filename'>" . t_libresign('Default filename to sign') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='default_filename' id='default_filename' size='80' value='" . $config->fields["default_filename"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='default_request_comment'>" . t_libresign('Comment sent to the signer of a document..') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='default_request_comment' id='default_request_comment' size='80' value='" . $config->fields["default_request_comment"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='default_accept_comment'>" . t_libresign('Comment used when a document is signed.') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='default_accept_comment' id='default_accept_comment' size='80' value='" . $config->fields["default_accept_comment"] . "'></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_2'>";
        echo "<td><label for='system_user_id'>" . t_libresign('User ID that will be used to attach the signed file to the ticket.') . "</label></td>";
        echo "<td colspan='3'><input type='text' name='system_user_id' id='system_user_id' size='80' value='" . $config->fields["system_user_id"] . "'></td>";
        echo "</tr>";

        self::showProjectInformation();

        $config->showFormButtons(['candel' => false]);
        return false;
    }

    private static function showProjectInformation(): void
    {
        $isPortuguese = str_starts_with((string) ($_SESSION['glpilanguage'] ?? ''), 'pt');
        $pricingUrl = $isPortuguese
            ? 'https://libresign.coop/pt-BR/pricing/'
            : 'https://libresign.coop/pricing/';
        $contactUrl = $isPortuguese
            ? 'https://libresign.coop/pt-BR/contact-us/'
            : 'https://libresign.coop/contact-us/';

        $supportTitle = htmlescape(t_libresign('Support the LibreSign project'));
        $supportText = htmlescape(t_libresign(
            'LibreSign is free and open-source software. Help keep the project sustainable by sponsoring its development, reporting issues, improving documentation, translating, or contributing code.'
        ));
        $sponsorLabel = htmlescape(t_libresign('Sponsor on GitHub'));
        $contributeLabel = htmlescape(t_libresign('Contribute to the project'));
        $communityLabel = htmlescape(t_libresign('Join the community'));
        $documentationLabel = htmlescape(t_libresign('Read the documentation'));

        $hostingTitle = htmlescape(t_libresign('Use LibreSign without self-hosting'));
        $hostingText = htmlescape(t_libresign(
            'Prefer not to install and maintain Nextcloud and LibreSign yourself? LibreCode offers managed LibreSign hosting and professional support for organizations.'
        ));
        $plansLabel = htmlescape(t_libresign('View hosted plans'));
        $contactLabel = htmlescape(t_libresign('Talk to LibreCode'));

        echo "<tr class='tab_bg_2'>";
        echo "<td colspan='4' class='p-3'>";
        echo "<div class='row g-3'>";

        echo "<div class='col-12 col-lg-6'>";
        echo "<div class='card h-100 border-primary-subtle'>";
        echo "<div class='card-body'>";
        echo "<h3 class='card-title'><i class='ti ti-heart text-danger me-1' aria-hidden='true'></i>{$supportTitle}</h3>";
        echo "<p class='text-secondary'>{$supportText}</p>";
        echo "<div class='d-flex flex-wrap gap-2 mb-3'>";
        echo "<a class='btn btn-primary' href='https://github.com/sponsors/libresign' target='_blank' rel='noopener noreferrer'><i class='ti ti-heart-handshake me-1' aria-hidden='true'></i>{$sponsorLabel}</a>";
        echo "<a class='btn btn-outline-primary' href='https://github.com/LibreSign/libresign' target='_blank' rel='noopener noreferrer'><i class='ti ti-brand-github me-1' aria-hidden='true'></i>{$contributeLabel}</a>";
        echo "</div>";
        echo "<div class='d-flex flex-wrap gap-3'>";
        echo "<a href='https://t.me/libresign' target='_blank' rel='noopener noreferrer'>{$communityLabel}</a>";
        echo "<a href='https://docs.libresign.coop/' target='_blank' rel='noopener noreferrer'>{$documentationLabel}</a>";
        echo "</div>";
        echo "</div>";
        echo "</div>";
        echo "</div>";

        echo "<div class='col-12 col-lg-6'>";
        echo "<div class='card h-100 border-success-subtle'>";
        echo "<div class='card-body'>";
        echo "<h3 class='card-title'><i class='ti ti-cloud-check text-success me-1' aria-hidden='true'></i>{$hostingTitle}</h3>";
        echo "<p class='text-secondary'>{$hostingText}</p>";
        echo "<div class='d-flex flex-wrap gap-2'>";
        echo "<a class='btn btn-success' href='{$pricingUrl}' target='_blank' rel='noopener noreferrer'><i class='ti ti-external-link me-1' aria-hidden='true'></i>{$plansLabel}</a>";
        echo "<a class='btn btn-outline-success' href='{$contactUrl}' target='_blank' rel='noopener noreferrer'><i class='ti ti-message-circle me-1' aria-hidden='true'></i>{$contactLabel}</a>";
        echo "</div>";
        echo "</div>";
        echo "</div>";
        echo "</div>";

        echo "</div>";
        echo "</td>";
        echo "</tr>";
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {

        if ($item->getType() == 'Config') {
            $config = new self();
            $config->showConfigForm();
        }
    }
}
