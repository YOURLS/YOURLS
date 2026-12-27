<?php
define( 'YOURLS_ADMIN', true );
require_once( dirname( __DIR__ ).'/includes/load-yourls.php' );
yourls_maybe_require_auth();

// Handle plugin administration pages
if( isset( $_GET['page'] ) && !empty( $_GET['page'] ) ) {
    yourls_plugin_admin_page( $_GET['page'] );
    die();
}

// Manual plugin update check. Remote lookups never run on a normal page load.
if( isset( $_POST['yourls_plugin_updates_check'] ) ) {
    yourls_verify_nonce( 'plugin_updates', $_POST['nonce'] ?? '' );

    try {
        $update_result = yourls_plugin_updates_refresh();
        $redirect_args = array(
            'success' => 'updates_checked',
            'updates' => (int) $update_result['updates'],
            'unknown' => (int) $update_result['unknown'],
        );
        if( !empty( $update_result['timed_out'] ) ) {
            $redirect_args['partial'] = 1;
        }
        yourls_redirect( yourls_add_query_arg( $redirect_args, yourls_admin_url( 'plugins.php' ) ), 303 );
        exit();
    } catch( \Throwable $e ) {
        yourls_debug_log( 'Plugin update check failed: ' . $e->getMessage() );
        yourls_add_notice( yourls__( 'Could not check plugin updates. The plugins page is still available.' ) );
    }
}

// Handle activation/deactivation of plugins
if( isset( $_GET['action'] ) ) {

    // Check nonce
    yourls_verify_nonce( 'manage_plugins', $_REQUEST['nonce'] ?? '');

    // Check plugin file is valid
    if(isset( $_GET['plugin'] ) && yourls_is_a_plugin_file(YOURLS_PLUGINDIR . '/' . $_GET['plugin'] . '/plugin.php') ) {

        // Activate / Deactive
        switch( $_GET['action'] ) {
            case 'activate':
                $result = yourls_activate_plugin( $_GET['plugin'].'/plugin.php' );
                if( $result === true ) {
                    yourls_redirect(yourls_admin_url('plugins.php?success=activated'), 302);
                    exit();
                }
                break;

            case 'deactivate':
                $result = yourls_deactivate_plugin( $_GET['plugin'].'/plugin.php' );
                if( $result === true ) {
                    yourls_redirect(yourls_admin_url('plugins.php?success=deactivated'), 302);
                    exit();
                }
                break;

            default:
                $result = yourls__( 'Unsupported action' );
                break;
        }
    } else {
        $result = yourls__( 'No plugin specified, or not a valid plugin' );
    }

    yourls_add_notice( $result );
}

// Handle message upon successful (de)activation or update check
if( isset( $_GET['success'] ) && ( ( $_GET['success'] == 'activated' ) OR ( $_GET['success'] == 'deactivated' ) OR ( $_GET['success'] == 'updates_checked' ) ) ) {
    if( $_GET['success'] == 'activated' ) {
        $message = yourls__( 'Plugin has been activated' );
    } elseif ( $_GET['success'] == 'deactivated' ) {
        $message = yourls__( 'Plugin has been deactivated' );
    } else {
        $updates = isset( $_GET['updates'] ) ? (int) $_GET['updates'] : 0;
        $unknown = isset( $_GET['unknown'] ) ? (int) $_GET['unknown'] : 0;
        $message = sprintf(
            yourls_n( '%s plugin has an update available.', '%s plugins have updates available.', $updates ),
            $updates
        );
        $message .= ' ' . sprintf(
            yourls_n( '%s plugin update status is unknown.', '%s plugin update statuses are unknown.', $unknown ),
            $unknown
        );
        if( !empty( $_GET['partial'] ) ) {
            $message .= ' ' . yourls__( 'The check stopped early to keep this page responsive. Run Check for updates again to finish.' );
        }
    }
    yourls_add_notice( $message );
}

yourls_html_head( 'plugins', yourls__( 'Manage Plugins' ) );
yourls_html_logo();
yourls_html_menu();
?>

    <main role="main">
    <h2><?php yourls_e( 'Plugins' ); ?></h2>

    <?php
    $plugins = (array)yourls_get_plugins();
    uasort( $plugins, 'yourls_plugins_sort_callback' );

    $count = count( $plugins );
    $plugins_count = sprintf( yourls_n( '%s plugin', '%s plugins', $count ), $count );
    $count_active = yourls_has_active_plugins();
    $update_cache = yourls_plugin_updates_cache();
    $updates_available = yourls_plugin_updates_available_count();
    ?>

    <p id="plugin_summary"><?php /* //translators: "you have '3 plugins' installed and '1' activated" */ yourls_se( 'You currently have <strong>%1$s</strong> installed, and <strong>%2$s</strong> activated', $plugins_count, $count_active ); ?></p>

    <div id="plugin_updates_bar">
        <form method="post" action="<?php echo yourls_esc_url( yourls_admin_url( 'plugins.php' ) ); ?>">
            <?php yourls_nonce_field( 'plugin_updates' ); ?>
            <input type="hidden" name="yourls_plugin_updates_check" value="1" />
            <input type="submit" class="button" value="<?php echo yourls_esc_attr__( 'Check for updates' ); ?>" />
        </form>
        <p class="plugin_updates_meta">
            <?php
            if( $update_cache['checked_at'] > 0 ) {
                echo yourls_esc_html( sprintf( yourls__( 'Last checked: %s' ), yourls_date_i18n( 'Y-m-d H:i', $update_cache['checked_at'] ) ) );
                if( ( time() - $update_cache['checked_at'] ) > yourls_plugin_updates_ttl() ) {
                    echo ' ' . yourls_esc_html( yourls__( 'Cached results may be stale. Run Check for updates to refresh them.' ) );
                }
            } else {
                yourls_e( 'Updates have not been checked yet. Results are cached and are not requested on every page load.' );
            }
            ?>
            <?php if( $updates_available > 0 ) : ?>
                <strong class="plugin_update_available"><?php echo yourls_esc_html( sprintf( yourls_n( '%s update available', '%s updates available', $updates_available ), $updates_available ) ); ?></strong>
            <?php endif; ?>
        </p>
        <p class="plugin_updates_filters">
            <button type="button" class="button" id="plugin_updates_only" aria-pressed="false"><?php yourls_e( 'Show updates only' ); ?></button>
        </p>
        <p><small><?php yourls_e( 'YOURLS does not install plugin updates automatically. Open the plugin source if you want to update a plugin yourself.' ); ?></small></p>
    </div>

    <table id="main_table" class="tblSorter" cellpadding="0" cellspacing="1">
    <thead>
        <tr>
            <th><?php yourls_e( 'Plugin Name' ); ?></th>
            <th><?php yourls_e( 'Version' ); ?></th>
            <th><?php yourls_e( 'Latest' ); ?></th>
            <th><?php yourls_e( 'Status' ); ?></th>
            <th><?php yourls_e( 'Description' ); ?></th>
            <th><?php yourls_e( 'Author' ); ?></th>
            <th><?php yourls_e( 'Action' ); ?></th>
        </tr>
    </thead>
    <tbody>
    <?php

    $nonce = yourls_create_nonce( 'manage_plugins' );

    foreach( $plugins as $file=>$plugin ) {

        // default fields to read from the plugin header
        $fields = array(
            'name'       => 'Plugin Name',
            'uri'        => 'Plugin URI',
            'desc'       => 'Description',
            'version'    => 'Version',
            'author'     => 'Author',
            'author_uri' => 'Author URI',
            'update_uri' => 'Update URI',
        );

        // Loop through all default fields, get value if any and reset it
        foreach( $fields as $field=>$value ) {
            if( isset( $plugin[ $value ] ) ) {
                $data[ $field ] = $plugin[ $value ];
            } else {
                $data[ $field ] = yourls__('(no info)');
                # If it's a URL, set to #
                if( in_array( $field, array('uri', 'author_uri', 'update_uri') ) ) {
                    $data[$field] = '#' . $data[$field];
                }
            }
            unset( $plugin[$value] );
        }

        $plugindir = trim( dirname( $file ), '/' );

        if( yourls_is_active_plugin( $file ) ) {
            $class = 'active';
            $action_url = yourls_nonce_url( 'manage_plugins', yourls_add_query_arg( array('action' => 'deactivate', 'plugin' => $plugindir ), yourls_admin_url('plugins.php') ) );
            $action_anchor = yourls__( 'Deactivate' );
        } else {
            $class = 'inactive';
            $action_url = yourls_nonce_url( 'manage_plugins', yourls_add_query_arg( array('action' => 'activate', 'plugin' => $plugindir ), yourls_admin_url('plugins.php') ) );
            $action_anchor = yourls__( 'Activate' );
        }

        $desc_html = yourls_esc_html( $data['desc'] );

        // Other "Fields: Value" in the header? Get them too
        if( $plugin ) {
            foreach( $plugin as $extra_field=>$extra_value ) {
                $desc_html .= "<br/>\n<em>" . yourls_esc_html( $extra_field ) . "</em>: " . yourls_esc_html( $extra_value );
                unset( $plugin[$extra_value] );
            }
        }

        $desc_html .= '<br/><small>' . yourls_esc_html( yourls_s( 'plugin file location: %s', $file) ) . '</small>';

        $update = yourls_plugin_updates_get( $file, array(
            'Version' => $data['version'],
        ) );
        $status_label = yourls_plugin_update_status_label( $update['status'] );
        $latest_label = $update['latest'] !== '' ? $update['latest'] : yourls__( 'Not checked' );
        if( $update['checked_at'] > 0 && $update['latest'] === '' ) {
            $latest_label = yourls__( 'Unknown' );
        }
        $status_class = 'plugin_update_' . $update['status'];
        if( $update['status'] === 'update_available' ) {
            $class .= ' update-available';
        }

        $latest_html = yourls_esc_html( $latest_label );
        if( $update['source'] !== '' && yourls_plugin_update_url_is_safe( $update['source'] ) ) {
            $latest_html = '<a href="' . yourls_esc_url( $update['source'] ) . '">' . $latest_html . '</a>';
        }

        printf(
            "<tr class='plugin %s'><td class='plugin_name'><a href='%s'>%s</a></td><td class='plugin_version'>%s</td><td class='plugin_latest'>%s</td><td class='plugin_update_status %s'>%s</td><td class='plugin_desc'>%s</td><td class='plugin_author'><a href='%s'>%s</a></td><td class='plugin_actions actions'><a href='%s'>%s</a></td></tr>",
            yourls_esc_attr( $class ),
            yourls_esc_url( $data['uri'] ),
            yourls_esc_html( $data['name'] ),
            yourls_esc_html( $data['version'] ),
            $latest_html,
            yourls_esc_attr( $status_class ),
            yourls_esc_html( $status_label ),
            $desc_html,
            yourls_esc_url( $data['author_uri'] ),
            yourls_esc_html( $data['author'] ),
            yourls_esc_url( $action_url ),
            yourls_esc_html( $action_anchor )
        );

    }
    ?>
    </tbody>
    </table>

    <script type="text/javascript">
    yourls_defaultsort = 0;
    yourls_defaultorder = 0;
    <?php if ($count_active) { ?>
    $('#plugin_summary').append('<span id="toggle_plugins">filter</span>');
    $('#toggle_plugins').css({'background':'transparent url("../images/filter.svg") top left no-repeat','display':'inline-block','text-indent':'-9999px','width':'16px','height':'16px','margin-left':'3px','cursor':'pointer'})
        .attr('title', '<?php echo yourls_esc_attr__( 'Toggle active/inactive plugins' ); ?>')
        .click(function(){
            $('#main_table tr.inactive').toggle();
        });
    <?php } ?>
    (function(){
        var onlyUpdates = false;
        var applying = false;
        var button = document.getElementById('plugin_updates_only');
        function applyUpdatesOnly() {
            if (applying) {
                return;
            }
            applying = true;
            try {
                var search = document.querySelector('.sk-plugins input[type="search"]');
                var rows = document.querySelectorAll('#main_table tr.plugin');
                if (!onlyUpdates) {
                    for (var i = 0; i < rows.length; i++) {
                        rows[i].hidden = false;
                    }
                    if (search) {
                        search.dispatchEvent(new Event('input'));
                    }
                    return;
                }
                var words = search ? search.value.toLowerCase().split(/\s+/) : [''];
                for (var r = 0; r < rows.length; r++) {
                    var text = rows[r].textContent.toLowerCase();
                    var searchHide = false;
                    for (var w = 0; w < words.length; w++) {
                        if (words[w] && text.indexOf(words[w]) === -1) {
                            searchHide = true;
                        }
                    }
                    rows[r].hidden = searchHide || !rows[r].classList.contains('update-available');
                }
            } finally {
                applying = false;
            }
        }
        function enhanceThemeFilters() {
            var fieldset = document.querySelector('.sk-plugins fieldset');
            if (!fieldset || fieldset.querySelector('[data-yourls-updates]')) {
                return;
            }
            var label = document.createElement('label');
            var radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'sk-show';
            radio.setAttribute('data-yourls-updates', '1');
            var text = document.createElement('span');
            var count = document.querySelectorAll('#main_table tr.plugin.update-available').length;
            text.textContent = <?php echo json_encode( yourls__( 'Updates' ) ); ?> + ' (' + count + ')';
            radio.addEventListener('change', function(){
                onlyUpdates = true;
                if (button) { button.setAttribute('aria-pressed', 'true'); }
                applyUpdatesOnly();
            });
            label.appendChild(radio);
            label.appendChild(text);
            fieldset.appendChild(label);
            var others = fieldset.querySelectorAll('input[name="sk-show"]:not([data-yourls-updates])');
            for (var i = 0; i < others.length; i++) {
                others[i].addEventListener('change', function(){
                    onlyUpdates = false;
                    if (button) { button.setAttribute('aria-pressed', 'false'); }
                    window.setTimeout(applyUpdatesOnly, 0);
                });
            }
            var search = document.querySelector('.sk-plugins input[type="search"]');
            if (search && !search.getAttribute('data-yourls-updates')) {
                search.setAttribute('data-yourls-updates', '1');
                search.addEventListener('input', function(){
                    if (onlyUpdates) {
                        window.setTimeout(applyUpdatesOnly, 0);
                    }
                });
            }
        }
        if (button) {
            button.addEventListener('click', function(){
                onlyUpdates = !onlyUpdates;
                button.setAttribute('aria-pressed', onlyUpdates ? 'true' : 'false');
                applyUpdatesOnly();
            });
        }
        document.addEventListener('DOMContentLoaded', enhanceThemeFilters);
        window.addEventListener('load', enhanceThemeFilters);
        if (window.MutationObserver) {
            var observer = new MutationObserver(function(){
                enhanceThemeFilters();
            });
            observer.observe(document.documentElement, { childList: true, subtree: true });
        }
        enhanceThemeFilters();
    })();
    </script>

    <p><?php yourls_e( 'If something goes wrong after you activate a plugin and you cannot use YOURLS or access this page, simply rename or delete its directory, or rename the plugin file to something different than <code>plugin.php</code>.' ); ?></p>

    <h3><?php yourls_e( 'More plugins' ); ?></h3>

    <p><?php yourls_e( 'For more plugins, head to the official <a href="http://yourls.org/awesome">Plugin list</a>.' ); ?></p>
    </main>

<?php yourls_html_footer(); ?>
