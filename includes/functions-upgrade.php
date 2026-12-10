<?php

/**
 * Upgrade YOURLS and DB schema
 *
 * Note to devs : prefer update function names using the SQL version, eg yourls_update_to_506(),
 * rather than using the YOURLS version number, eg yourls_update_to_18(). This is to allow having
 * multiple SQL update during the dev cycle of the same YOURLS version
 *
 * @param string|int $step
 * @param string $oldver
 * @param string $newver
 * @param string|int $oldsql
 * @param string|int $newsql
 * @return void
 */
function yourls_upgrade(int|string $step, string $oldver, string $newver, int|string $oldsql, int|string $newsql): void {

    /**
     *  Sanitize input. Two notes :
     *  - they should already be sanitized in the caller, eg admin/upgrade.php
     *    (but hey, let's make sure)
     *  - some vars may not be used at the moment
     *    (and this is ok, they are here in case a future upgrade procedure needs them)
     */
    $step   = intval($step);
    $oldsql = intval($oldsql);
    $newsql = intval($newsql);
    $oldver = yourls_sanitize_version($oldver);
    $newver = yourls_sanitize_version($newver);

    // Upgrading from 1.3 (DB version 100) is no longer supported
    if( $oldsql < 200 ) {
        echo '<p class="error">' . yourls__( 'Upgrading from YOURLS 1.3 is not supported. Please first upgrade with YOURLS 1.10.6 or an older release.' ) . '</p>';
        return;
    }

    yourls_maintenance_mode(true);

    // other upgrades which are done in a single pass
    switch( $step ) {

    case 1:
    case 2:
        if( $oldsql < 210 )
            yourls_upgrade_to_141();

        if( $oldsql < 220 )
            yourls_upgrade_to_143();

        if( $oldsql < 250 )
            yourls_upgrade_to_15();

        if( $oldsql < 482 )
            yourls_upgrade_482(); // that was somewhere 1.5 and 1.5.1 ...

        if( $oldsql < 506 ) {
            /**
             * 505 was the botched update with the wrong collation, see #2766
             * 506 is the updated collation.
             * We want :
             *      people on 505 to update to 506
             *      people before 505 to update to the FIXED complete upgrade
             */
            if( $oldsql == 505 ) {
                yourls_upgrade_505_to_506();
            } else {
                yourls_upgrade_to_506();
            }
        }

        if( $oldsql < 507 ) {
            yourls_upgrade_to_507();
        }

        yourls_redirect_javascript( yourls_nonce_url( 'upgrade', yourls_admin_url( 'upgrade.php?step=3' ) ) );

        break;

    case 3:
        // Update options to reflect latest version
        yourls_update_option( 'version', YOURLS_VERSION );
        yourls_update_option( 'db_version', YOURLS_DB_VERSION );
        yourls_maintenance_mode(false);
        break;
    }
}

/************************** 1.6 -> 1.8 **************************/

/**
 * Add sort index for fast URL lookups.
 * DB version 507.
 */
function yourls_upgrade_to_507() {
    echo "<p>Adding index for url column. Please wait...</p>";

    $table = YOURLS_DB_TABLE_URL;

    $query = sprintf("ALTER TABLE `%s` ADD INDEX `url_idx` (`url`(50));", $table);

    try {
        yourls_get_db('write-upgrade_to_507')->perform($query);
    } catch (\Exception $e) {
        echo "<p class='error'>Unable to update the DB.</p>";
        echo "<p>Could not index urls. You will have to fix things manually :(. The error was
        <pre>";
        echo $e->getMessage();
        echo "\n</pre>";
        die();
    }

    echo "<p class='success'>OK!</p>";
}

/**
 * Update to 506, just the fix for people who had updated to master on 1.7.10
 *
 */
function yourls_upgrade_505_to_506() {
    echo "<p>Updating DB. Please wait...</p>";
    // Fix collation which was wrongly set at first to utf8mb4_unicode_ci
    $query = sprintf('ALTER TABLE `%s` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;', YOURLS_DB_TABLE_URL);

    try {
        yourls_get_db('write-upgrade_505_to_506')->perform($query);
    } catch (\Exception $e) {
        echo "<p class='error'>Unable to update the DB.</p>";
        echo "<p>Could not change collation. You will have to fix things manually :(. The error was
        <pre>";
        echo $e->getMessage();
        echo "\n</pre>";
        die();
    }

    echo "<p class='success'>OK!</p>";
}

/**
 * Update to 506
 *
 */
function yourls_upgrade_to_506() {
    $ydb = yourls_get_db('write-upgrade_to_506');
    $error_msg = [];

    echo "<p>Updating DB. Please wait...</p>";

    $queries = array(
        'database charset'     => sprintf('ALTER DATABASE `%s` CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci;', YOURLS_DB_NAME),
        'options charset'      => sprintf('ALTER TABLE `%s` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;', YOURLS_DB_TABLE_OPTIONS),
        'short URL varchar'    => sprintf("ALTER TABLE `%s` CHANGE `keyword` `keyword` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '';", YOURLS_DB_TABLE_URL),
        'short URL type url'   => sprintf("ALTER TABLE `%s` CHANGE `url` `url` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;", YOURLS_DB_TABLE_URL),
        'short URL type title' => sprintf("ALTER TABLE `%s` CHANGE `title` `title` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci", YOURLS_DB_TABLE_URL),
        'short URL charset'    => sprintf('ALTER TABLE `%s` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;', YOURLS_DB_TABLE_URL),
    );

    foreach($queries as $what => $query) {
        try {
            $ydb->perform($query);
        } catch (\Exception $e) {
            $error_msg[] = $e->getMessage();
        }
    }

    if( $error_msg ) {
        echo "<p class='error'>Unable to update the DB.</p>";
        echo "<p>You will have to manually fix things, sorry for the inconvenience :(</p>";
        echo "<p>The errors were:
        <pre>";
        foreach( $error_msg as $error ) {
            echo "$error\n";
        }
        echo "</pre>";
        die();
    }

    echo "<p class='success'>OK!</p>";
}

/************************** 1.5 -> 1.6 **************************/

/**
 * Upgrade r482
 *
 */
function yourls_upgrade_482() {
    // Change URL title charset to UTF8
    $table_url = YOURLS_DB_TABLE_URL;
    $sql = "ALTER TABLE `$table_url` CHANGE `title` `title` TEXT CHARACTER SET utf8;";
    yourls_get_db('write-upgrade_482')->perform( $sql );
    echo "<p>Updating table structure. Please wait...</p>";
}

/************************** 1.4.3 -> 1.5 **************************/

/**
 * Main func for upgrade from 1.4.3 to 1.5
 *
 */
function yourls_upgrade_to_15( ) {
    // Create empty 'active_plugins' entry in the option if needed
    if( yourls_get_option( 'active_plugins' ) === false )
        yourls_add_option( 'active_plugins', array() );
    echo "<p>Enabling the plugin API. Please wait...</p>";

    // Alter URL table to store titles
    $table_url = YOURLS_DB_TABLE_URL;
    $sql = "ALTER TABLE `$table_url` ADD `title` TEXT AFTER `url`;";
    yourls_get_db('write-upgrade_to_15')->perform( $sql );
    echo "<p>Updating table structure. Please wait...</p>";

    // Update .htaccess
    yourls_create_htaccess();
    echo "<p>Updating .htaccess file. Please wait...</p>";
}

/************************** 1.4.1 -> 1.4.3 **************************/

/**
 * Main func for upgrade from 1.4.1 to 1.4.3
 *
 */
function yourls_upgrade_to_143( ) {
    // Check if we have 'keyword' (borked install) or 'shorturl' (ok install)
    $ydb = yourls_get_db('write-upgrade_to_143');
    $table_log = YOURLS_DB_TABLE_LOG;
    $sql = "SHOW COLUMNS FROM `$table_log`";
    $cols = $ydb->fetchObjects( $sql );
    if ( $cols[2]->Field == 'keyword' ) {
        $sql = "ALTER TABLE `$table_log` CHANGE `keyword` `shorturl` VARCHAR( 200 ) BINARY;";
        $ydb->query( $sql );
    }
    echo "<p>Structure of existing tables updated. Please wait...</p>";
}

/************************** 1.4 -> 1.4.1 **************************/

/**
 * Main func for upgrade from 1.4 to 1.4.1
 *
 */
function yourls_upgrade_to_141( ) {
    // Kill old cookies from 1.3 and prior
    setcookie('yourls_username', '', time() - 3600 );
    setcookie('yourls_password', '', time() - 3600 );
    // alter table URL
    yourls_alter_url_table_to_141();
    // recreate the htaccess file if needed
    yourls_create_htaccess();
}

/**
 * Alter table URL to 1.4.1
 *
 */
function yourls_alter_url_table_to_141() {
    $table_url = YOURLS_DB_TABLE_URL;
    $alter = "ALTER TABLE `$table_url` CHANGE `keyword` `keyword` VARCHAR( 200 ) BINARY, CHANGE `url` `url` TEXT BINARY ";
    yourls_get_db('write-alter_url_table_to_141')->perform( $alter );
    echo "<p>Structure of existing tables updated. Please wait...</p>";
}
