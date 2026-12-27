<?php
/**
 * Plugin update checks for the Manage Plugins screen.
 *
 * Results are cached. Remote lookups run only when an administrator asks
 * for a check, never on a normal page load.
 *
 * @since 1.10.7
 */

/**
 * Cache lifetime for plugin update results, in seconds.
 *
 * @since 1.10.7
 * @return int
 */
function yourls_plugin_updates_ttl(): int {
    $ttl = (int) yourls_apply_filter( 'plugin_updates_ttl', 12 * 3600 );
    return $ttl > 0 ? $ttl : 12 * 3600;
}

/**
 * Read the cached plugin update payload.
 *
 * @since 1.10.7
 * @return array{checked_at:int,plugins:array}
 */
function yourls_plugin_updates_cache(): array {
    $cache = yourls_get_option( 'plugin_update_checks', array() );
    if ( !is_array( $cache ) ) {
        $cache = array();
    }

    $plugins = ( isset( $cache['plugins'] ) && is_array( $cache['plugins'] ) ) ? $cache['plugins'] : array();

    return array(
        'checked_at' => isset( $cache['checked_at'] ) ? (int) $cache['checked_at'] : 0,
        'plugins'    => $plugins,
    );
}

/**
 * Return cached update info for one plugin file, or a not-yet-checked default.
 *
 * @since 1.10.7
 * @param string $file Plugin basename, for example folder/plugin.php
 * @param array  $plugin Plugin header data
 * @return array{installed:string,latest:string,status:string,source:string,package:string,checked_at:int}
 */
function yourls_plugin_updates_get( string $file, array $plugin ): array {
    $installed = isset( $plugin['Version'] ) ? yourls_plugin_update_normalize_version( (string) $plugin['Version'] ) : '';
    $cache     = yourls_plugin_updates_cache();
    $row       = isset( $cache['plugins'][ $file ] ) && is_array( $cache['plugins'][ $file ] ) ? $cache['plugins'][ $file ] : array();

    $latest = isset( $row['latest'] ) ? (string) $row['latest'] : '';
    $status = isset( $row['status'] ) ? (string) $row['status'] : 'unknown';
    $source = isset( $row['source'] ) ? (string) $row['source'] : '';
    $package = isset( $row['package'] ) ? (string) $row['package'] : '';
    $checked_at = isset( $row['checked_at'] ) ? (int) $row['checked_at'] : 0;

    if ( !in_array( $status, array( 'update_available', 'up_to_date', 'unknown' ), true ) ) {
        $status = 'unknown';
    }

    if ( $installed !== '' && $latest !== '' && $checked_at > 0 ) {
        $status = yourls_plugin_update_status( $installed, $latest );
    }

    return array(
        'installed'  => $installed,
        'latest'     => $latest,
        'status'     => $status,
        'source'     => $source,
        'package'    => $package,
        'checked_at' => $checked_at,
    );
}

/**
 * Human label for an update status key.
 *
 * @since 1.10.7
 * @param string $status Status key
 * @return string
 */
function yourls_plugin_update_status_label( string $status ): string {
    switch ( $status ) {
        case 'update_available':
            return yourls__( 'Update available' );
        case 'up_to_date':
            return yourls__( 'Up to date' );
        default:
            return yourls__( 'Unknown' );
    }
}

/**
 * Compare installed and latest versions.
 *
 * @since 1.10.7
 * @param string $installed Installed version
 * @param string $latest Latest known version
 * @return string update_available, up_to_date, or unknown
 */
function yourls_plugin_update_status( string $installed, string $latest ): string {
    $installed = yourls_plugin_update_normalize_version( $installed );
    $latest    = yourls_plugin_update_normalize_version( $latest );

    if ( $installed === '' || $latest === '' ) {
        return 'unknown';
    }

    return version_compare( $latest, $installed, '>' ) ? 'update_available' : 'up_to_date';
}

/**
 * Extract a comparable version string.
 *
 * Requires at least one dot so issue numbers and years are ignored.
 *
 * @since 1.10.7
 * @param string $raw Raw version or tag text
 * @return string
 */
function yourls_plugin_update_normalize_version( string $raw ): string {
    $raw = trim( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) );
    $raw = preg_replace( '/^v/i', '', $raw );
    if ( !is_string( $raw ) || $raw === '' ) {
        return '';
    }

    if ( preg_match( '/(\d+\.\d+(?:\.\d+){0,2}(?:[.-][0-9A-Za-z]+)*)/', $raw, $matches ) ) {
        return $matches[1];
    }

    return '';
}

/**
 * Parse a GitHub repository URL into owner, repo, and optional path.
 *
 * @since 1.10.7
 * @param string $url Plugin or update URL
 * @return array{owner:string,repo:string,path:string}|null
 */
function yourls_plugin_update_parse_github_url( string $url ): ?array {
    $url = trim( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
    if ( $url === '' ) {
        return null;
    }

    $parts = parse_url( $url );
    if ( !is_array( $parts ) || empty( $parts['host'] ) ) {
        return null;
    }

    $host = strtolower( (string) $parts['host'] );
    if ( $host !== 'github.com' && $host !== 'www.github.com' ) {
        return null;
    }

    $path = isset( $parts['path'] ) ? trim( (string) $parts['path'], '/' ) : '';
    if ( $path === '' ) {
        return null;
    }

    $segments = explode( '/', $path );
    if ( count( $segments ) < 2 ) {
        return null;
    }

    $owner = $segments[0];
    $repo  = preg_replace( '/\.git$/i', '', $segments[1] );
    if ( !is_string( $repo ) || $owner === '' || $repo === '' ) {
        return null;
    }

    if ( !preg_match( '/^[A-Za-z0-9_.-]+$/', $owner ) || !preg_match( '/^[A-Za-z0-9_.-]+$/', $repo ) ) {
        return null;
    }

    $subpath = '';
    if ( count( $segments ) >= 4 && in_array( $segments[2], array( 'tree', 'blob' ), true ) ) {
        $subpath = implode( '/', array_slice( $segments, 4 ) );
        $subpath = preg_replace( '#/plugin\.php$#i', '', $subpath );
        $subpath = is_string( $subpath ) ? trim( $subpath, '/' ) : '';
    }

    return array(
        'owner' => $owner,
        'repo'  => $repo,
        'path'  => $subpath,
    );
}

/**
 * Collect version strings from a GitHub Atom feed.
 *
 * @since 1.10.7
 * @param string $atom Atom XML
 * @return array List of normalized versions
 */
function yourls_plugin_update_versions_from_atom( string $atom ): array {
    $versions = array();

    if ( preg_match_all( '#/(?:releases/tag|tags)/([^"\'<\s]+)#i', $atom, $matches ) ) {
        foreach ( $matches[1] as $tag ) {
            $version = yourls_plugin_update_normalize_version( rawurldecode( $tag ) );
            if ( $version !== '' ) {
                $versions[] = $version;
            }
        }
    }

    if ( preg_match_all( '#<title>([^<]+)</title>#i', $atom, $titles ) ) {
        foreach ( $titles[1] as $title ) {
            $version = yourls_plugin_update_normalize_version( $title );
            if ( $version !== '' ) {
                $versions[] = $version;
            }
        }
    }

    return array_values( array_unique( $versions ) );
}

/**
 * Pick the highest version from a list.
 *
 * @since 1.10.7
 * @param array $versions Version strings
 * @return string
 */
function yourls_plugin_update_highest_version( array $versions ): string {
    $best = '';
    foreach ( $versions as $version ) {
        $version = yourls_plugin_update_normalize_version( (string) $version );
        if ( $version === '' ) {
            continue;
        }
        if ( $best === '' || version_compare( $version, $best, '>' ) ) {
            $best = $version;
        }
    }
    return $best;
}

/**
 * Read a version from a JSON update document.
 *
 * Accepts {"version":"1.2.3"} or {"latest":"1.2.3"}.
 *
 * @since 1.10.7
 * @param string $body Response body
 * @return string
 */
function yourls_plugin_update_version_from_json( string $body ): string {
    $data = json_decode( $body, true );
    if ( !is_array( $data ) ) {
        return '';
    }

    foreach ( array( 'version', 'latest', 'new_version' ) as $key ) {
        if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
            $version = yourls_plugin_update_normalize_version( (string) $data[ $key ] );
            if ( $version !== '' ) {
                return $version;
            }
        }
    }

    return '';
}

/**
 * Read a Version header from a remote plugin.php body.
 *
 * @since 1.10.7
 * @param string $body File contents
 * @return string
 */
function yourls_plugin_update_version_from_plugin_header( string $body ): string {
    $body = substr( $body, 0, 8192 );
    if ( !preg_match( '!/\*(.*?)\*/!ms', $body, $block ) ) {
        return '';
    }

    if ( preg_match( '/^[ \t\*]*Version:\s*(.+)$/mi', $block[1], $matches ) ) {
        return yourls_plugin_update_normalize_version( $matches[1] );
    }

    return '';
}

/**
 * Read a Plugin Name header from a remote plugin.php body.
 *
 * @since 1.10.7
 * @param string $body File contents
 * @return string
 */
function yourls_plugin_update_name_from_plugin_header( string $body ): string {
    $body = substr( $body, 0, 8192 );
    if ( !preg_match( '!/\*(.*?)\*/!ms', $body, $block ) ) {
        return '';
    }

    if ( preg_match( '/^[ \t\*]*Plugin Name:\s*(.+)$/mi', $block[1], $matches ) ) {
        return trim( $matches[1] );
    }

    return '';
}

/**
 * Compare plugin names loosely so punctuation and case do not matter.
 *
 * @since 1.10.7
 * @param string $left First name
 * @param string $right Second name
 * @return bool
 */
function yourls_plugin_update_names_match( string $left, string $right ): bool {
    $normalize = static function( string $name ): string {
        $name = strtolower( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) );
        $name = preg_replace( '/[^a-z0-9]+/', '', $name );
        return is_string( $name ) ? $name : '';
    };

    $left  = $normalize( $left );
    $right = $normalize( $right );

    return $left !== '' && $left === $right;
}

/**
 * Whether a URL looks like a public HTTP(S) update URL.
 *
 * This checks scheme, host shape, and local IP literals only. It does not
 * resolve DNS, so confirm screens and plugin lists stay fast. Actual remote
 * requests still use yourls_plugin_update_url_is_safe().
 *
 * @since 1.10.7
 * @param string $url URL to test
 * @return bool
 */
function yourls_plugin_update_url_has_safe_shape( string $url ): bool {
    $url = yourls_sanitize_url( $url );
    if ( $url === '' ) {
        return false;
    }

    $parts = parse_url( $url );
    if ( !is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
        return false;
    }

    $scheme = strtolower( (string) $parts['scheme'] );
    if ( $scheme !== 'http' && $scheme !== 'https' ) {
        return false;
    }

    $host = strtolower( trim( (string) $parts['host'], '[]' ) );
    if ( $host === '' || $host === 'localhost' || substr( $host, -6 ) === '.local' || substr( $host, -10 ) === '.localhost' ) {
        return false;
    }

    if ( filter_var( $host, FILTER_VALIDATE_IP ) !== false && function_exists( 'yourls_ip_is_local' ) && yourls_ip_is_local( $host ) ) {
        return false;
    }

    return true;
}

/**
 * Whether a URL is safe to request for an update check.
 *
 * DNS results are cached for the current request so repeated checks of the
 * same host do not wait on the resolver again.
 *
 * @since 1.10.7
 * @param string $url URL to test
 * @return bool
 */
function yourls_plugin_update_url_is_safe( string $url ): bool {
    static $host_is_local = array();

    if ( !yourls_plugin_update_url_has_safe_shape( $url ) ) {
        return false;
    }

    $parts = parse_url( yourls_sanitize_url( $url ) );
    $host  = isset( $parts['host'] ) ? (string) $parts['host'] : '';
    $key   = strtolower( $host );

    if ( !array_key_exists( $key, $host_is_local ) ) {
        $host_is_local[ $key ] = function_exists( 'yourls_host_is_local' ) && yourls_host_is_local( $host );
    }

    return !$host_is_local[ $key ];
}

/**
 * Fetch a remote URL for an update check. Failures return an empty string.
 *
 * @since 1.10.7
 * @param string $url URL to fetch
 * @return string
 */
function yourls_plugin_update_http_get( string $url ): string {
    if ( !yourls_plugin_update_url_is_safe( $url ) ) {
        return '';
    }

    $options = array(
        'timeout' => 4,
    );
    if ( function_exists( 'yourls_http_options_no_local_redirect' ) ) {
        $options = array_merge( $options, yourls_http_options_no_local_redirect() );
    }

    try {
        $response = yourls_http_get( $url, array( 'Accept' => 'application/atom+xml, application/json, text/plain, */*' ), array(), $options );
    } catch ( \Throwable $e ) {
        yourls_debug_log( 'Plugin update check failed: ' . $e->getMessage() );
        return '';
    }

    if ( !is_object( $response ) || empty( $response->status_code ) || (int) $response->status_code !== 200 ) {
        return '';
    }

    return isset( $response->body ) ? (string) $response->body : '';
}

/**
 * Look up the latest version of a GitHub-hosted plugin.
 *
 * Prefers release and tag feeds, then the Version header in plugin.php.
 *
 * @since 1.10.7
 * @param array $github Parsed GitHub repo
 * @return array{latest:string,source:string}
 */
function yourls_plugin_update_from_github( array $github, string $expected_name = '' ): array {
    $owner = rawurlencode( $github['owner'] );
    $repo  = rawurlencode( $github['repo'] );
    $home  = 'https://github.com/' . $github['owner'] . '/' . $github['repo'];

    $paths = array();
    if ( $github['path'] !== '' ) {
        $paths[] = $github['path'] . '/plugin.php';
    }
    $paths[] = 'plugin.php';
    $paths[] = $github['repo'] . '/plugin.php';
    $paths[] = strtolower( $github['repo'] ) . '/plugin.php';

    $found_plugin_file = false;
    foreach ( array_unique( $paths ) as $path ) {
        $raw  = 'https://raw.githubusercontent.com/' . $owner . '/' . $repo . '/HEAD/' . str_replace( '%2F', '/', rawurlencode( $path ) );
        $body = yourls_plugin_update_http_get( $raw );
        if ( $body === '' ) {
            continue;
        }

        $remote_name = yourls_plugin_update_name_from_plugin_header( $body );
        if ( $expected_name !== '' && $remote_name !== '' && !yourls_plugin_update_names_match( $expected_name, $remote_name ) ) {
            continue;
        }

        $found_plugin_file = true;
        $latest = yourls_plugin_update_version_from_plugin_header( $body );
        if ( $latest !== '' ) {
            return array( 'latest' => $latest, 'source' => $home );
        }
    }

    // Repo tags are only trusted when this GitHub project actually contains the plugin file.
    // Otherwise a monorepo or theme tag would be reported as a plugin update.
    if ( !$found_plugin_file ) {
        return array( 'latest' => '', 'source' => $home );
    }

    $releases = yourls_plugin_update_http_get( 'https://github.com/' . $owner . '/' . $repo . '/releases.atom' );
    $latest   = yourls_plugin_update_highest_version( yourls_plugin_update_versions_from_atom( $releases ) );
    if ( $latest !== '' ) {
        return array( 'latest' => $latest, 'source' => $home . '/releases' );
    }

    $tags   = yourls_plugin_update_http_get( 'https://github.com/' . $owner . '/' . $repo . '/tags.atom' );
    $latest = yourls_plugin_update_highest_version( yourls_plugin_update_versions_from_atom( $tags ) );
    if ( $latest !== '' ) {
        return array( 'latest' => $latest, 'source' => $home . '/tags' );
    }

    return array( 'latest' => '', 'source' => $home );
}

/**
 * Look up the latest version from an Update URI.
 *
 * @since 1.10.7
 * @param string $url Update URI
 * @return array{latest:string,source:string}
 */
function yourls_plugin_update_from_update_uri( string $url ): array {
    $github = yourls_plugin_update_parse_github_url( $url );
    if ( is_array( $github ) ) {
        return yourls_plugin_update_from_github( $github );
    }

    $body = yourls_plugin_update_http_get( $url );
    if ( $body === '' ) {
        return array( 'latest' => '', 'source' => $url );
    }

    $latest = yourls_plugin_update_version_from_json( $body );
    if ( $latest === '' ) {
        $latest = yourls_plugin_update_version_from_plugin_header( $body );
    }

    return array( 'latest' => $latest, 'source' => $url );
}

/**
 * Resolve the latest known version for one plugin.
 *
 * @since 1.10.7
 * @param array $plugin Plugin header data
 * @return array{latest:string,source:string}
 */
function yourls_plugin_update_lookup( array $plugin ): array {
    $update_uri = isset( $plugin['Update URI'] ) ? trim( html_entity_decode( (string) $plugin['Update URI'], ENT_QUOTES, 'UTF-8' ) ) : '';
    if ( $update_uri !== '' ) {
        return yourls_plugin_update_from_update_uri( $update_uri );
    }

    $plugin_uri = isset( $plugin['Plugin URI'] ) ? trim( html_entity_decode( (string) $plugin['Plugin URI'], ENT_QUOTES, 'UTF-8' ) ) : '';
    $github     = yourls_plugin_update_parse_github_url( $plugin_uri );
    if ( is_array( $github ) ) {
        $name = isset( $plugin['Plugin Name'] ) ? (string) $plugin['Plugin Name'] : '';
        return yourls_plugin_update_from_github( $github, $name );
    }

    return array( 'latest' => '', 'source' => '' );
}

/**
 * Refresh cached update results for installed plugins.
 *
 * Stops remote work when the time budget is exhausted so the plugins page
 * still renders. Does not download or install plugin files.
 *
 * @since 1.10.7
 * @return array{checked:int,updates:int,unknown:int,timed_out:bool}
 */
function yourls_plugin_updates_refresh(): array {
    $plugins = (array) yourls_get_plugins();
    $cache   = yourls_plugin_updates_cache();
    $rows    = $cache['plugins'];
    $now     = time();
    $budget  = (int) yourls_apply_filter( 'plugin_updates_time_budget', 50 );
    $deadline = $now + max( 10, $budget );
    $timed_out = false;

    if ( function_exists( 'set_time_limit' ) ) {
        @set_time_limit( max( 30, $budget + 10 ) );
    }

    $checked = 0;
    $updates = 0;
    $unknown = 0;

    foreach ( $plugins as $file => $plugin ) {
        if ( !is_array( $plugin ) ) {
            continue;
        }

        $installed = isset( $plugin['Version'] ) ? yourls_plugin_update_normalize_version( (string) $plugin['Version'] ) : '';

        if ( time() >= $deadline ) {
            $timed_out = true;
            if ( !isset( $rows[ $file ] ) ) {
                $rows[ $file ] = array(
                    'installed'  => $installed,
                    'latest'     => '',
                    'status'     => 'unknown',
                    'source'     => '',
                    'checked_at' => $now,
                );
            }
            $unknown++;
            continue;
        }

        try {
            $found = yourls_plugin_update_lookup( $plugin );
        } catch ( \Throwable $e ) {
            yourls_debug_log( 'Plugin update lookup failed for ' . $file . ': ' . $e->getMessage() );
            $found = array( 'latest' => '', 'source' => '' );
        }

        $latest = isset( $found['latest'] ) ? (string) $found['latest'] : '';
        $source = isset( $found['source'] ) ? (string) $found['source'] : '';
        $status = yourls_plugin_update_status( $installed, $latest );

        $rows[ $file ] = array(
            'installed'  => $installed,
            'latest'     => $latest,
            'status'     => $status,
            'source'     => $source,
            'checked_at' => $now,
        );

        $checked++;
        if ( $status === 'update_available' ) {
            $updates++;
        } elseif ( $status === 'unknown' ) {
            $unknown++;
        }
    }

    yourls_update_option( 'plugin_update_checks', array(
        'checked_at' => $now,
        'plugins'    => $rows,
    ) );

    return array(
        'checked'   => $checked,
        'updates'   => $updates,
        'unknown'   => $unknown,
        'timed_out' => $timed_out,
    );
}

/**
 * Count cached plugins with an available update.
 *
 * @since 1.10.7
 * @return int
 */
function yourls_plugin_updates_available_count(): int {
    $count = 0;
    foreach ( yourls_plugin_updates_cache()['plugins'] as $row ) {
        if ( is_array( $row ) && isset( $row['status'] ) && $row['status'] === 'update_available' ) {
            $count++;
        }
    }
    return $count;
}
