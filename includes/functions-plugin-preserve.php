<?php
/**
 * Preserve plugin settings across a confirmed plugin update.
 *
 * YOURLS options are never deleted by an update. Settings files inside the
 * plugin folder are copied back after the new plugin files are written.
 *
 * @since 1.10.7
 */

/**
 * Recursively copy a directory.
 *
 * @since 1.10.7
 * @param string $src Source directory
 * @param string $dst Destination directory
 * @return bool
 */
function yourls_plugin_update_copy_dir( string $src, string $dst ): bool {
    if ( !is_dir( $src ) ) {
        return false;
    }
    if ( !is_dir( $dst ) && !@mkdir( $dst, 0755, true ) ) {
        return false;
    }

    $items = scandir( $src );
    if ( !is_array( $items ) ) {
        return false;
    }

    foreach ( $items as $item ) {
        if ( $item === '.' || $item === '..' ) {
            continue;
        }
        $from = $src . '/' . $item;
        $to   = $dst . '/' . $item;
        if ( is_dir( $from ) ) {
            if ( !yourls_plugin_update_copy_dir( $from, $to ) ) {
                return false;
            }
        } elseif ( is_file( $from ) ) {
            if ( !@copy( $from, $to ) ) {
                return false;
            }
        }
    }
    return true;
}

/**
 * Recursively delete a directory created for an update.
 *
 * @since 1.10.7
 * @param string $dir Directory
 * @return void
 */
function yourls_plugin_update_rmdir( string $dir ): void {
    if ( !is_dir( $dir ) ) {
        return;
    }
    $items = scandir( $dir );
    if ( !is_array( $items ) ) {
        return;
    }
    foreach ( $items as $item ) {
        if ( $item === '.' || $item === '..' ) {
            continue;
        }
        $path = $dir . '/' . $item;
        if ( is_dir( $path ) && !is_link( $path ) ) {
            yourls_plugin_update_rmdir( $path );
        } else {
            @unlink( $path );
        }
    }
    @rmdir( $dir );
}

/**
 * Relative paths that should survive a plugin folder replace.
 *
 * @since 1.10.7
 * @param string $plugin Plugin folder
 * @return array
 */
function yourls_plugin_update_preserve_names( string $plugin ): array {
    $names = array( 'config.php', 'settings.php', 'config.json', 'settings.json', 'config.ini', '.env' );
    if ( function_exists( 'yourls_plugin_update_header_value' ) ) {
        $extra = yourls_plugin_update_header_value( $plugin, 'Update Preserve' );
        if ( $extra !== '' ) {
            foreach ( preg_split( '/\s*,\s*/', $extra ) as $name ) {
                $name = str_replace( '\\', '/', trim( (string) $name ) );
                if ( $name === '' || strpos( $name, '..' ) !== false ) {
                    continue;
                }
                $names[] = $name;
            }
        }
    }
    $names = yourls_apply_filter( 'plugin_update_preserve_files', $names, $plugin );
    return is_array( $names ) ? array_values( array_unique( $names ) ) : array();
}

/**
 * Whether a relative plugin path looks like a settings file.
 *
 * @since 1.10.7
 * @param string $relative Relative path
 * @param array  $preserve Extra preserve names
 * @return bool
 */
function yourls_plugin_update_is_settings_file( string $relative, array $preserve ): bool {
    $relative = str_replace( '\\', '/', $relative );
    $base     = strtolower( basename( $relative ) );
    $lower    = array_map( 'strtolower', $preserve );
    if ( in_array( $relative, $preserve, true ) || in_array( $base, $lower, true ) ) {
        return true;
    }
    if ( in_array( $base, array( 'config.php', 'settings.php', 'config.json', 'settings.json', 'config.ini', '.env' ), true ) ) {
        return true;
    }
    return substr( $base, -10 ) === '.local.php';
}

/**
 * Copy settings files from a backup over the updated plugin folder.
 *
 * @since 1.10.7
 * @param string $backup_plugin Backup of the previous plugin folder
 * @param string $live_plugin Live plugin folder
 * @param array  $preserve Extra preserve names
 * @return int Number of restored files
 */
function yourls_plugin_update_restore_settings_files( string $backup_plugin, string $live_plugin, array $preserve ): int {
    $restored = 0;
    if ( !is_dir( $backup_plugin ) || !is_dir( $live_plugin ) ) {
        return 0;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $backup_plugin, FilesystemIterator::SKIP_DOTS )
    );
    foreach ( $iterator as $file ) {
        if ( !$file->isFile() ) {
            continue;
        }
        $full     = $file->getPathname();
        $relative = ltrim( str_replace( '\\', '/', substr( $full, strlen( $backup_plugin ) ) ), '/' );
        if ( $relative === '' || strpos( $relative, '..' ) !== false ) {
            continue;
        }
        if ( !yourls_plugin_update_is_settings_file( $relative, $preserve ) ) {
            continue;
        }
        $target = $live_plugin . '/' . $relative;
        $parent = dirname( $target );
        if ( !is_dir( $parent ) && !@mkdir( $parent, 0755, true ) ) {
            continue;
        }
        if ( @copy( $full, $target ) ) {
            $restored++;
        }
    }
    return $restored;
}

/**
 * Snapshot YOURLS options so a missing option can be restored.
 *
 * Values are written only to the backup file. They are never logged.
 *
 * @since 1.10.7
 * @param string $file Destination PHP file that returns the snapshot
 * @return bool
 */
function yourls_plugin_update_snapshot_options( string $file ): bool {
    if ( function_exists( 'yourls_get_all_options' ) ) {
        yourls_get_all_options();
    }

    global $ydb;
    $options = array();
    if ( isset( $ydb->option ) && is_array( $ydb->option ) ) {
        $options = $ydb->option;
    }

    $payload = "<?php\n// Plugin update option snapshot. Do not publish.\nreturn " . var_export( $options, true ) . ";\n";
    $ok      = false !== file_put_contents( $file, $payload );
    if ( $ok ) {
        @chmod( $file, 0600 );
    }
    return $ok;
}

/**
 * Restore any YOURLS option that disappeared during an update.
 *
 * Existing option values are left unchanged.
 *
 * @since 1.10.7
 * @param string $file Snapshot file
 * @return int Restored option count
 */
function yourls_plugin_update_restore_missing_options( string $file ): int {
    if ( !is_readable( $file ) ) {
        return 0;
    }
    $snapshot = include $file;
    if ( !is_array( $snapshot ) ) {
        return 0;
    }
    $restored = 0;
    foreach ( $snapshot as $name => $value ) {
        if ( !is_string( $name ) || $name === '' ) {
            continue;
        }
        $sentinel = new \stdClass();
        $current  = yourls_get_option( $name, $sentinel );
        if ( $current === $sentinel ) {
            yourls_update_option( $name, $value );
            $restored++;
        }
    }
    return $restored;
}
