<?php
/**
 * Install a plugin update after an administrator confirms it.
 *
 * Updates never run on page load. Options stored in YOURLS are left alone.
 * Settings files inside the plugin folder are copied back after the new files land.
 *
 * @since 1.10.7
 */

/**
 * Whether a plugin folder name is a safe relative plugins path.
 *
 * @since 1.10.7
 * @param string $plugin Plugin folder, for example google-safe-browsing
 * @return bool
 */
function yourls_plugin_update_plugin_id_ok( string $plugin ): bool {
    $plugin = str_replace( '\\', '/', $plugin );
    if ( $plugin === '' || strpos( $plugin, '..' ) !== false || strpos( $plugin, './' ) !== false ) {
        return false;
    }
    if ( !preg_match( '#^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?$#', $plugin ) ) {
        return false;
    }
    $file = YOURLS_PLUGINDIR . '/' . $plugin . '/plugin.php';
    return yourls_is_a_plugin_file( $file );
}

/**
 * Read an optional plugin header value.
 *
 * @since 1.10.7
 * @param string $plugin Plugin folder
 * @param string $field Header field
 * @return string
 */
function yourls_plugin_update_header_value( string $plugin, string $field ): string {
    $data = yourls_get_plugin_data( YOURLS_PLUGINDIR . '/' . $plugin . '/plugin.php' );
    if ( !is_array( $data ) || !isset( $data[ $field ] ) ) {
        return '';
    }
    return trim( html_entity_decode( (string) $data[ $field ], ENT_QUOTES, 'UTF-8' ) );
}

/**
 * Candidate package URLs for a plugin update.
 *
 * Confirm screens only need the candidate list. DNS and download checks run
 * later, after the administrator confirms the update.
 *
 * @since 1.10.7
 * @param string $plugin Plugin folder
 * @param array  $update Cached update row
 * @return array
 */
function yourls_plugin_update_package_urls( string $plugin, array $update ): array {
    $urls   = array();
    $latest = isset( $update['latest'] ) ? (string) $update['latest'] : '';
    $cached = isset( $update['package'] ) ? trim( (string) $update['package'] ) : '';
    if ( $cached !== '' && yourls_plugin_update_url_has_safe_shape( $cached ) ) {
        $urls[] = $cached;
    }

    $package_header = yourls_plugin_update_header_value( $plugin, 'Update Package' );
    if ( $package_header !== '' && yourls_plugin_update_url_has_safe_shape( $package_header ) ) {
        $urls[] = $package_header;
    }

    $update_uri = yourls_plugin_update_header_value( $plugin, 'Update URI' );
    $plugin_uri = yourls_plugin_update_header_value( $plugin, 'Plugin URI' );
    $github     = yourls_plugin_update_parse_github_url( $update_uri !== '' ? $update_uri : $plugin_uri );
    if ( is_array( $github ) ) {
        $owner = rawurlencode( $github['owner'] );
        $repo  = rawurlencode( $github['repo'] );
        if ( $latest !== '' ) {
            $urls[] = 'https://codeload.github.com/' . $owner . '/' . $repo . '/zip/refs/tags/' . rawurlencode( $latest );
            $urls[] = 'https://codeload.github.com/' . $owner . '/' . $repo . '/zip/refs/tags/v' . rawurlencode( $latest );
        }
        $urls[] = 'https://codeload.github.com/' . $owner . '/' . $repo . '/zip/HEAD';
    }

    $safe = array();
    foreach ( $urls as $url ) {
        if ( yourls_plugin_update_url_has_safe_shape( $url ) && !in_array( $url, $safe, true ) ) {
            $safe[] = $url;
        }
    }
    return $safe;
}

/**
 * Download a remote package to a local zip file.
 *
 * @since 1.10.7
 * @param string $url Package URL
 * @param string $dest Destination file
 * @return bool
 */
function yourls_plugin_update_download_package( string $url, string $dest ): bool {
    if ( !yourls_plugin_update_url_is_safe( $url ) ) {
        return false;
    }

    $options = array(
        'timeout' => 20,
    );
    if ( function_exists( 'yourls_http_options_no_local_redirect' ) ) {
        $options = array_merge( $options, yourls_http_options_no_local_redirect() );
    }

    try {
        $response = yourls_http_get( $url, array( 'Accept' => 'application/zip, application/octet-stream, */*' ), array(), $options );
    } catch ( \Throwable $e ) {
        yourls_debug_log( 'Plugin update download failed: ' . $e->getMessage() );
        return false;
    }

    if ( !is_object( $response ) || empty( $response->status_code ) || (int) $response->status_code !== 200 ) {
        return false;
    }

    $body = isset( $response->body ) ? (string) $response->body : '';
    $max  = (int) yourls_apply_filter( 'plugin_update_package_max_bytes', 15 * 1024 * 1024 );
    if ( $body === '' || strlen( $body ) > $max ) {
        return false;
    }
    if ( strncmp( $body, 'PK', 2 ) !== 0 ) {
        return false;
    }

    return false !== file_put_contents( $dest, $body );
}

/**
 * Find the plugin.php directory inside an extracted zip.
 *
 * @since 1.10.7
 * @param string $extract Extracted zip root
 * @param string $plugin Installed plugin folder
 * @param string $expected_name Installed plugin name
 * @return string
 */
function yourls_plugin_update_find_extracted_root( string $extract, string $plugin, string $expected_name ): string {
    $candidates = array(
        $extract . '/' . $plugin . '/plugin.php',
        $extract . '/plugin.php',
    );
    foreach ( $candidates as $file ) {
        if ( is_readable( $file ) ) {
            return dirname( $file );
        }
    }

    $found    = array();
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $extract, FilesystemIterator::SKIP_DOTS )
    );
    foreach ( $iterator as $file ) {
        if ( $file->isFile() && $file->getFilename() === 'plugin.php' ) {
            $found[] = $file->getPathname();
        }
    }
    if ( count( $found ) === 1 ) {
        return dirname( $found[0] );
    }
    foreach ( $found as $file ) {
        $name = yourls_plugin_update_name_from_plugin_header( (string) file_get_contents( $file ) );
        if ( $expected_name !== '' && yourls_plugin_update_names_match( $expected_name, $name ) ) {
            return dirname( $file );
        }
        $relative = str_replace( '\\', '/', substr( dirname( $file ), strlen( $extract ) ) );
        if ( trim( $relative, '/' ) === $plugin || basename( dirname( $file ) ) === $plugin ) {
            return dirname( $file );
        }
    }
    return '';
}

/**
 * Extract a zip, rejecting path traversal entries.
 *
 * @since 1.10.7
 * @param string $zipfile Zip path
 * @param string $extract Destination directory
 * @return bool
 */
function yourls_plugin_update_extract_zip( string $zipfile, string $extract ): bool {
    if ( !class_exists( 'ZipArchive' ) ) {
        return false;
    }
    $zip = new ZipArchive();
    if ( true !== $zip->open( $zipfile ) ) {
        return false;
    }
    if ( !is_dir( $extract ) && !@mkdir( $extract, 0755, true ) ) {
        $zip->close();
        return false;
    }
    for ( $i = 0; $i < $zip->numFiles; $i++ ) {
        $name = str_replace( '\\', '/', (string) $zip->getNameIndex( $i ) );
        if ( $name === '' || strpos( $name, '..' ) !== false || strpos( $name, ':' ) !== false ) {
            $zip->close();
            return false;
        }
    }
    $ok = $zip->extractTo( $extract );
    $zip->close();
    return (bool) $ok;
}

/**
 * Recalculate one cached plugin row from the installed version.
 *
 * Used after a confirmed update. Does not contact remote servers.
 *
 * @since 1.10.7
 * @param string $file Plugin basename
 * @return void
 */
function yourls_plugin_updates_refresh_one( string $file ): void {
    $plugins = (array) yourls_get_plugins();
    $plugin  = isset( $plugins[ $file ] ) && is_array( $plugins[ $file ] ) ? $plugins[ $file ] : array();
    $cache   = yourls_plugin_updates_cache();
    $row     = isset( $cache['plugins'][ $file ] ) && is_array( $cache['plugins'][ $file ] ) ? $cache['plugins'][ $file ] : array();

    $installed = isset( $plugin['Version'] ) ? yourls_plugin_update_normalize_version( (string) $plugin['Version'] ) : '';
    $latest    = isset( $row['latest'] ) ? (string) $row['latest'] : '';
    $row['installed']  = $installed;
    $row['status']     = yourls_plugin_update_status( $installed, $latest );
    $row['checked_at'] = time();
    $cache['plugins'][ $file ] = $row;

    yourls_update_option( 'plugin_update_checks', array(
        'checked_at' => $cache['checked_at'],
        'plugins'    => $cache['plugins'],
    ) );
}

/**
 * Apply one confirmed plugin update.
 *
 * Does not run uninstall.php and does not delete YOURLS options.
 *
 * @since 1.10.7
 * @param string $plugin Plugin folder
 * @return array{ok:bool,message:string,backup:string}
 */
function yourls_plugin_update_apply( string $plugin ): array {
    $fail = static function( string $message ): array {
        return array( 'ok' => false, 'message' => $message, 'backup' => '' );
    };

    if ( !yourls_plugin_update_plugin_id_ok( $plugin ) ) {
        return $fail( yourls__( 'No plugin specified, or not a valid plugin' ) );
    }

    $file    = $plugin . '/plugin.php';
    $plugins = (array) yourls_get_plugins();
    $header  = isset( $plugins[ $file ] ) && is_array( $plugins[ $file ] ) ? $plugins[ $file ] : array();
    $update  = yourls_plugin_updates_get( $file, $header );
    if ( $update['status'] !== 'update_available' ) {
        return $fail( yourls__( 'This plugin does not have an update available.' ) );
    }

    $urls = yourls_plugin_update_package_urls( $plugin, $update );
    if ( !$urls ) {
        return $fail( yourls__( 'No safe download package is known for this plugin.' ) );
    }

    $stamp      = gmdate( 'Ymd-His' );
    $backup_dir = YOURLS_USERDIR . '/plugin-backups/' . $stamp . '-' . preg_replace( '/[^A-Za-z0-9._-]+/', '-', $plugin );
    $work_dir   = rtrim( sys_get_temp_dir(), '/\\' ) . '/yourls-plugin-update-' . $stamp . '-' . bin2hex( random_bytes( 4 ) );
    if ( !@mkdir( $backup_dir, 0700, true ) || !@mkdir( $work_dir, 0700, true ) ) {
        return $fail( yourls__( 'Could not create a backup before updating the plugin.' ) );
    }
    @file_put_contents( YOURLS_USERDIR . '/plugin-backups/index.html', (string) @file_get_contents( YOURLS_USERDIR . '/index.html' ) );

    $live_plugin = YOURLS_PLUGINDIR . '/' . $plugin;
    if ( !yourls_plugin_update_copy_dir( $live_plugin, $backup_dir . '/plugin' ) ) {
        yourls_plugin_update_rmdir( $work_dir );
        return $fail( yourls__( 'Could not back up the plugin directory.' ) );
    }
    yourls_plugin_update_snapshot_options( $backup_dir . '/options-snapshot.php' );

    $zipfile = $work_dir . '/package.zip';
    $got     = false;
    foreach ( $urls as $url ) {
        if ( yourls_plugin_update_download_package( $url, $zipfile ) ) {
            $got = true;
            break;
        }
    }
    if ( !$got ) {
        yourls_plugin_update_rmdir( $work_dir );
        return $fail( yourls__( 'Could not download the plugin update package.' ) );
    }

    $extract = $work_dir . '/extract';
    if ( !yourls_plugin_update_extract_zip( $zipfile, $extract ) ) {
        yourls_plugin_update_rmdir( $work_dir );
        return $fail( yourls__( 'Could not read the plugin update package.' ) );
    }

    $expected = isset( $header['Plugin Name'] ) ? (string) $header['Plugin Name'] : '';
    $root     = yourls_plugin_update_find_extracted_root( $extract, $plugin, $expected );
    if ( $root === '' || !is_readable( $root . '/plugin.php' ) ) {
        yourls_plugin_update_rmdir( $work_dir );
        return $fail( yourls__( 'The update package did not contain this plugin.' ) );
    }

    if ( !yourls_plugin_update_copy_dir( $root, $live_plugin ) ) {
        yourls_plugin_update_copy_dir( $backup_dir . '/plugin', $live_plugin );
        yourls_plugin_update_rmdir( $work_dir );
        return $fail( yourls__( 'Could not write the updated plugin files. The previous plugin files were restored.' ) );
    }

    yourls_plugin_update_restore_settings_files( $backup_dir . '/plugin', $live_plugin, yourls_plugin_update_preserve_names( $plugin ) );
    yourls_plugin_update_restore_missing_options( $backup_dir . '/options-snapshot.php' );
    yourls_plugin_update_rmdir( $work_dir );

    yourls_plugin_updates_refresh_one( $file );

    return array(
        'ok'      => true,
        'message' => yourls__( 'Plugin updated. Settings stored in YOURLS options and plugin settings files were preserved.' ),
        'backup'  => $backup_dir,
    );
}

/**
 * Print the confirmation screen for one plugin update.
 *
 * @since 1.10.7
 * @param string $plugin Plugin folder
 * @param string $cancel_url URL used by Cancel
 * @return void
 */
function yourls_plugin_update_confirm_page( string $plugin, string $cancel_url ): void {
    $file    = $plugin . '/plugin.php';
    $plugins = (array) yourls_get_plugins();
    $header  = isset( $plugins[ $file ] ) && is_array( $plugins[ $file ] ) ? $plugins[ $file ] : array();
    $update  = yourls_plugin_updates_get( $file, $header );
    $name    = isset( $header['Plugin Name'] ) ? (string) $header['Plugin Name'] : $plugin;
    $urls    = yourls_plugin_update_package_urls( $plugin, $update );

    yourls_html_head( 'plugins', yourls__( 'Confirm plugin update' ) );
    yourls_html_logo();
    yourls_html_menu();
    ?>
    <main role="main">
    <h2><?php yourls_e( 'Confirm plugin update' ); ?></h2>
    <div id="plugin_update_confirm">
        <p><?php echo yourls_esc_html( sprintf( yourls__( 'Update %s from version %s to version %s?' ), $name, $update['installed'] !== '' ? $update['installed'] : yourls__( 'Unknown' ), $update['latest'] !== '' ? $update['latest'] : yourls__( 'Unknown' ) ) ); ?></p>
        <p><?php yourls_e( 'YOURLS will back up the plugin folder and saved options first. Plugin settings, including keys stored in YOURLS options, are kept. Cancel leaves the plugin unchanged.' ); ?></p>
        <?php if ( $update['status'] !== 'update_available' ) : ?>
            <p><?php yourls_e( 'This plugin does not have an update available.' ); ?></p>
            <p><a class="button" href="<?php echo yourls_esc_url( $cancel_url ); ?>"><?php yourls_e( 'Cancel' ); ?></a></p>
        <?php elseif ( !$urls ) : ?>
            <p><?php yourls_e( 'No safe download package is known for this plugin.' ); ?></p>
            <p><a class="button" href="<?php echo yourls_esc_url( $cancel_url ); ?>"><?php yourls_e( 'Cancel' ); ?></a></p>
        <?php else : ?>
            <form method="post" action="<?php echo yourls_esc_url( yourls_admin_url( 'plugins.php' ) ); ?>">
                <?php yourls_nonce_field( 'plugin_update' ); ?>
                <input type="hidden" name="yourls_plugin_update_apply" value="1" />
                <input type="hidden" name="plugin" value="<?php echo yourls_esc_attr( $plugin ); ?>" />
                <input type="submit" class="button" value="<?php echo yourls_esc_attr__( 'Confirm update' ); ?>" />
                <a class="button" href="<?php echo yourls_esc_url( $cancel_url ); ?>"><?php yourls_e( 'Cancel' ); ?></a>
            </form>
        <?php endif; ?>
    </div>
    </main>
    <?php
    yourls_html_footer();
}
