<?php
/*
 -------------------------------------------------------------------------
 LibreSign plugin for GLPI
 Copyright (C) 2021 by the LibreSign Development Team.

 https://github.com/pluginsGLPI/libresign
 -------------------------------------------------------------------------

 LICENSE

 This file is part of LibreSign.

 LibreSign is free software; you can redistribute it and/or modify
 it under the terms of the GNU General Public License as published by
 the Free Software Foundation; either version 2 of the License, or
 (at your option) any later version.

 LibreSign is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU General Public License for more details.

 You should have received a copy of the GNU General Public License
 along with LibreSign. If not, see <http://www.gnu.org/licenses/>.
 --------------------------------------------------------------------------
 */

/**
 * Plugin install process
 *
 * @return boolean
 */
function plugin_libresign_install() {
   global $DB;

   if (!$DB->tableExists("glpi_plugin_libresign_files")) {
      $query = "CREATE TABLE `glpi_plugin_libresign_files` (
                  `ticket_id` int unsigned NOT NULL,
                  `request_date` timestamp DEFAULT CURRENT_TIMESTAMP NOT NULL,
                  `response_date` timestamp NULL DEFAULT NULL,
                  `user_id` int unsigned NOT NULL,
                  `file_uuid` varchar(36) NOT NULL,
                  `documents_id` int unsigned DEFAULT NULL,
                  INDEX (`ticket_id`),
                  INDEX (`user_id`),
                  INDEX (`file_uuid`),
                  INDEX (`documents_id`)
               )
               ENGINE=InnoDB
               DEFAULT CHARSET=utf8mb4
               COLLATE=utf8mb4_unicode_ci;";
      if ($DB->doQuery($query) === false) {
         throw new RuntimeException($DB->error());
      }
   }

   if (!$DB->fieldExists('glpi_plugin_libresign_files', 'documents_id')) {
      $query = "ALTER TABLE `glpi_plugin_libresign_files`
                  ADD COLUMN `documents_id` int unsigned DEFAULT NULL AFTER `file_uuid`,
                  ADD INDEX (`documents_id`)";
      if ($DB->doQuery($query) === false) {
         throw new RuntimeException(
            'Error while adding documents_id to glpi_plugin_libresign_files<br>' . $DB->error()
         );
      }
   }

   if (!$DB->tableExists('glpi_plugin_libresign_configs')) {
      $query = "CREATE TABLE `glpi_plugin_libresign_configs`(
                  `id` int unsigned NOT NULL,
                  `nextcloud_url`  VARCHAR(255) NULL,
                  `username`  VARCHAR(255) NULL,
                  `password`  VARCHAR(255) NULL,
                  `callback_token`  VARCHAR(64) NULL,
                  `default_display_name`  VARCHAR(255) NULL,
                  `default_filename`  VARCHAR(255) NULL,
                  `default_request_comment`  TEXT NULL,
                  `default_accept_comment`  TEXT NULL,
                  `system_user_id` int unsigned NOT NULL DEFAULT 0,
                  `date_mod` timestamp NULL DEFAULT NULL,
                  PRIMARY KEY  (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
      if ($DB->doQuery($query) === false) {
         throw new RuntimeException(
            'Error in creating glpi_plugin_libresign_configs<br>' . $DB->error()
         );
      }

   } elseif (!$DB->fieldExists('glpi_plugin_libresign_configs', 'callback_token')) {
      $query = "ALTER TABLE `glpi_plugin_libresign_configs`
                  ADD COLUMN `callback_token` VARCHAR(64) NULL
                  AFTER `password`";
      if ($DB->doQuery($query) === false) {
         throw new RuntimeException(
            'Error while adding callback_token to glpi_plugin_libresign_configs<br>' . $DB->error()
         );
      }
      $DB->update('glpi_plugin_libresign_configs', [
         'callback_token' => bin2hex(random_bytes(32))
      ], [
         'id' => 1
      ]);
   }

   $config = $DB->request([
      'COUNT' => 'count',
      'FROM' => 'glpi_plugin_libresign_configs',
      'WHERE' => ['id' => 1]
   ])->current();
   if ((int) $config['count'] === 0) {
      $inserted = $DB->insert('glpi_plugin_libresign_configs', [
         'id' => 1,
         'nextcloud_url' => '$DOMAIN/apps/libresign/api/0.1/sign/register',
         'username' => null,
         'password' => null,
         'callback_token' => bin2hex(random_bytes(32)),
         'default_display_name' => 'firstname',
         'default_filename' => t_libresign('Accept'),
         'default_request_comment' => t_libresign('Validate GLPI Ticket'),
         'default_accept_comment' => t_libresign('Digitally signed on LibreSign'),
         'system_user_id' => 0,
         'date_mod' => null
      ]);
      if (!$inserted) {
         throw new RuntimeException(
            'Error while creating the LibreSign default configuration: ' . $DB->error()
         );
      }
   }
   return true;
}

/**
 * Plugin uninstall process
 *
 * @return boolean
 */
function plugin_libresign_uninstall() {
   global $DB;

   if ($DB->tableExists("glpi_plugin_libresign_files")) {
      $query = "DROP TABLE `glpi_plugin_libresign_files`";
      if ($DB->doQuery($query) === false) {
         throw new RuntimeException("error deleting glpi_plugin_libresign_files");
      }
   }
   if ($DB->tableExists('glpi_plugin_libresign_configs')) {
      $query = "DROP TABLE `glpi_plugin_libresign_configs`";
      if ($DB->doQuery($query) === false) {
         throw new RuntimeException("error deleting glpi_plugin_libresign_configs");
      }
   }

   return true;
}
