<?php
define( 'YOURLS_ADMIN', true );
require_once( dirname( __DIR__ ).'/includes/load-yourls.php' );
yourls_maybe_require_auth();

// Handle plugin administration pages
if( isset( $_GET['page'] ) && !empty( $_GET['page'] ) ) {
    yourls_plugin_admin_page( $_GET['page'] );
    die();
}

$plugin_list_url = yourls_admin_url( 'plugins.php' );
if( function_exists( 'yourls_plugin_list_params' ) ) {
    $list_params = yourls_plugin_list_params();
    $plugin_list_url = yourls_plugin_list_url( $list_params );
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
        $redirect = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, $redirect_args ) : yourls_add_query_arg( $redirect_args, yourls_admin_url( 'plugins.php' ) );
        yourls_redirect( $redirect, 303 );
        exit();
    } catch( \Throwable $e ) {
        yourls_debug_log( 'Plugin update check failed: ' . $e->getMessage() );
        yourls_add_notice( yourls__( 'Could not check plugin updates. The plugins page is still available.' ) );
    }
}

// Confirmed plugin update. GET only shows the confirmation screen.
if( isset( $_POST['yourls_plugin_update_apply'] ) ) {
    yourls_verify_nonce( 'plugin_update', $_POST['nonce'] ?? '' );
    $plugin = isset( $_POST['plugin'] ) && !is_array( $_POST['plugin'] ) ? (string) $_POST['plugin'] : '';
    try {
        $applied = yourls_plugin_update_apply( $plugin );
        if( !empty( $applied['ok'] ) ) {
            $redirect = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, array( 'success' => 'updated' ) ) : yourls_admin_url( 'plugins.php?success=updated' );
            yourls_redirect( $redirect, 303 );
            exit();
        }
        yourls_add_notice( $applied['message'] );
    } catch( \Throwable $e ) {
        yourls_debug_log( 'Plugin update failed: ' . $e->getMessage() );
        yourls_add_notice( yourls__( 'Could not update the plugin. The previous files and settings were left in place when possible.' ) );
    }
}

if( isset( $_GET['action'] ) && $_GET['action'] === 'update' ) {
    yourls_verify_nonce( 'plugin_update', $_REQUEST['nonce'] ?? '' );
    $plugin = isset( $_GET['plugin'] ) && !is_array( $_GET['plugin'] ) ? (string) $_GET['plugin'] : '';
    if( !yourls_plugin_update_plugin_id_ok( $plugin ) ) {
        yourls_add_notice( yourls__( 'No plugin specified, or not a valid plugin' ) );
    } else {
        yourls_plugin_update_confirm_page( $plugin, $plugin_list_url );
        die();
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
                    $redirect = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, array( 'success' => 'activated' ) ) : yourls_admin_url('plugins.php?success=activated');
                    yourls_redirect( $redirect, 302 );
                    exit();
                }
                break;

            case 'deactivate':
                $result = yourls_deactivate_plugin( $_GET['plugin'].'/plugin.php' );
                if( $result === true ) {
                    $redirect = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, array( 'success' => 'deactivated' ) ) : yourls_admin_url('plugins.php?success=deactivated');
                    yourls_redirect( $redirect, 302 );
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
if( isset( $_GET['success'] ) && in_array( $_GET['success'], array( 'activated', 'deactivated', 'updates_checked', 'updated' ), true ) ) {
    if( $_GET['success'] == 'activated' ) {
        $message = yourls__( 'Plugin has been activated' );
    } elseif ( $_GET['success'] == 'deactivated' ) {
        $message = yourls__( 'Plugin has been deactivated' );
    } elseif ( $_GET['success'] == 'updated' ) {
        $message = yourls__( 'Plugin updated. Settings stored in YOURLS options and plugin settings files were preserved.' );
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
    $count_inactive = $count - (int) $count_active;
    $show = isset( $_GET['show'] ) && !is_array( $_GET['show'] ) ? strtolower( (string) $_GET['show'] ) : 'all';
    if( !in_array( $show, array( 'all', 'active', 'inactive', 'updates' ), true ) ) {
        $show = 'all';
    }
    $page_plugins = $plugins;
    if( function_exists( 'yourls_plugin_list_filter' ) ) {
        $list_counts = yourls_plugin_list_counts( $plugins );
        $list_counts['updates'] = $updates_available;
        $filtered_plugins = yourls_plugin_list_filter( $plugins, $list_params );
        $paged_list = yourls_plugin_list_paginate( $filtered_plugins, $list_params );
        $list_params = $paged_list['params'];
        $page_plugins = $paged_list['plugins'];
        $show = $list_params['show'];
    }
    ?>

    <p id="plugin_summary"><?php /* //translators: "you have '3 plugins' installed and '1' activated" */ yourls_se( 'You currently have <strong>%1$s</strong> installed, and <strong>%2$s</strong> activated', $plugins_count, $count_active ); ?></p>

    <div id="plugin_updates_bar">
        <form method="post" action="<?php echo yourls_esc_url( $plugin_list_url ); ?>">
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
        <p><small><?php yourls_e( 'YOURLS does not install plugin updates automatically. Use Update on a plugin, then confirm, if you want to install a newer version.' ); ?></small></p>
    </div>

    <div id="plugin_status_filters">
        <label><input type="radio" name="plugin-show" value="all"<?php echo $show === 'all' ? ' checked="checked"' : ''; ?> /> <?php echo yourls_esc_html( sprintf( yourls__( 'All (%s)' ), $count ) ); ?></label>
        <label><input type="radio" name="plugin-show" value="active"<?php echo $show === 'active' ? ' checked="checked"' : ''; ?> /> <?php echo yourls_esc_html( sprintf( yourls__( 'Active (%s)' ), (int) $count_active ) ); ?></label>
        <label><input type="radio" name="plugin-show" value="inactive"<?php echo $show === 'inactive' ? ' checked="checked"' : ''; ?> /> <?php echo yourls_esc_html( sprintf( yourls__( 'Inactive (%s)' ), (int) $count_inactive ) ); ?></label>
        <label><input type="radio" name="plugin-show" value="updates" data-yourls-updates="1"<?php echo $show === 'updates' ? ' checked="checked"' : ''; ?> /> <?php echo yourls_esc_html( sprintf( yourls__( 'Updates (%s)' ), (int) $updates_available ) ); ?></label>
    </div>

    <?php if( function_exists( 'yourls_plugin_list_filters_html' ) ) { yourls_plugin_list_filters_html( $list_params, $list_counts ); } ?>

    <p id="plugin_updates_empty" role="status"<?php echo ( $show === 'updates' && (int) $updates_available === 0 ) ? '' : ' hidden="hidden"'; ?>>
        <?php
        if( $update_cache['checked_at'] < 1 ) {
            yourls_e( 'Updates have not been checked yet. Run Check for updates to look for newer plugin versions.' );
        } else {
            yourls_e( 'No plugin updates are available.' );
        }
        ?>
    </p>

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

    foreach( $page_plugins as $file=>$plugin ) {

        // default fields to read from the plugin header
        $fields = array(
            'name'            => 'Plugin Name',
            'uri'             => 'Plugin URI',
            'desc'            => 'Description',
            'version'         => 'Version',
            'author'          => 'Author',
            'author_uri'      => 'Author URI',
            'update_uri'      => 'Update URI',
            'update_package'  => 'Update Package',
            'update_preserve' => 'Update Preserve',
        );

        // Loop through all default fields, get value if any and reset it
        foreach( $fields as $field=>$value ) {
            if( isset( $plugin[ $value ] ) ) {
                $data[ $field ] = $plugin[ $value ];
            } else {
                $data[ $field ] = yourls__('(no info)');
                # If it's a URL, set to #
                if( in_array( $field, array('uri', 'author_uri', 'update_uri', 'update_package') ) ) {
                    $data[$field] = '#' . $data[$field];
                }
            }
            unset( $plugin[$value] );
        }

        $plugindir = trim( dirname( $file ), '/' );

        if( yourls_is_active_plugin( $file ) ) {
            $class = 'active';
            $action_base = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, array('action' => 'deactivate', 'plugin' => $plugindir ) ) : yourls_add_query_arg( array('action' => 'deactivate', 'plugin' => $plugindir ), yourls_admin_url('plugins.php') );
            $action_url = yourls_nonce_url( 'manage_plugins', $action_base );
            $action_anchor = yourls__( 'Deactivate' );
        } else {
            $class = 'inactive';
            $action_base = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, array('action' => 'activate', 'plugin' => $plugindir ) ) : yourls_add_query_arg( array('action' => 'activate', 'plugin' => $plugindir ), yourls_admin_url('plugins.php') );
            $action_url = yourls_nonce_url( 'manage_plugins', $action_base );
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
            $class .= ' update-available updates';
        }

        $latest_html = yourls_esc_html( $latest_label );
        if( $update['source'] !== '' && yourls_plugin_update_url_has_safe_shape( $update['source'] ) ) {
            $latest_html = '<a href="' . yourls_esc_url( $update['source'] ) . '">' . $latest_html . '</a>';
        }

        $actions_html = '<a href="' . yourls_esc_url( $action_url ) . '">' . yourls_esc_html( $action_anchor ) . '</a>';
        if( $update['status'] === 'update_available' ) {
            $update_base = function_exists( 'yourls_plugin_list_url' ) ? yourls_plugin_list_url( $list_params, array( 'action' => 'update', 'plugin' => $plugindir ) ) : yourls_add_query_arg( array( 'action' => 'update', 'plugin' => $plugindir ), yourls_admin_url( 'plugins.php' ) );
            $update_url = yourls_nonce_url( 'plugin_update', $update_base );
            $actions_html .= ' <a class="plugin_update_now" href="' . yourls_esc_url( $update_url ) . '">' . yourls_esc_html__( 'Update' ) . '</a>';
        }

        printf(
            "<tr class='plugin %s'><td class='plugin_name'><a href='%s'>%s</a></td><td class='plugin_version'>%s</td><td class='plugin_latest'>%s</td><td class='plugin_update_status %s'>%s</td><td class='plugin_desc'>%s</td><td class='plugin_author'><a href='%s'>%s</a></td><td class='plugin_actions actions'>%s</td></tr>",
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
            $actions_html
        );

    }
    ?>
    </tbody>
    </table>

    <?php if( function_exists( 'yourls_plugin_list_pagination_html' ) ) { yourls_plugin_list_pagination_html( $list_params, (int) $paged_list['total_pages'], (int) $paged_list['from'], (int) $paged_list['to'], (int) $paged_list['total'] ); } ?>

    <script type="text/javascript">
    yourls_defaultsort = 0;
    yourls_defaultorder = 0;
    <?php if ($count_active) { ?>
    $('#plugin_summary').append('<span id="toggle_plugins">filter</span>');
    $('#toggle_plugins').css({'background':'transparent url("../images/filter.svg") top left no-repeat','display':'inline-block','text-indent':'-9999px','width':'16px','height':'16px','margin-left':'3px','cursor':'pointer'})
        .attr('title', '<?php echo yourls_esc_attr__( 'Toggle active/inactive plugins' ); ?>')
        .click(function(){
            <?php if( function_exists( 'yourls_plugin_list_url' ) ) { ?>
            window.location.href = <?php echo json_encode( yourls_plugin_list_url( $list_params, array( 'show' => ( $list_params['show'] === 'active' ? 'all' : 'active' ), 'paged' => 1 ) ) ); ?>;
            <?php } else { ?>
            $('#main_table tr.inactive').toggle();
            <?php } ?>
        });
    <?php } ?>
    <?php if( function_exists( 'yourls_plugin_list_url' ) ) { ?>
    window.yourlsPluginList = <?php echo json_encode( array(
        'all'      => (int) $list_counts['all'],
        'active'   => (int) $list_counts['active'],
        'inactive' => (int) $list_counts['inactive'],
        'updates'  => (int) $updates_available,
        'show'     => $list_params['show'],
        'search'   => $list_params['search'],
        'paged'    => (int) $list_params['paged'],
        'perpage'  => ( (int) $list_params['perpage'] !== yourls_plugin_list_default_per_page() ) ? (int) $list_params['perpage'] : 0,
        'base'     => yourls_admin_url( 'plugins.php' ),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
    <?php } ?>
    window.yourlsPluginUpdatesUi = <?php echo json_encode( array(
        'show'         => $show,
        'updatesLabel' => yourls__( 'Updates' ),
        'invalidPage'  => yourls__( 'Enter a valid page number.' ),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
    </script>
    <script src="<?php yourls_site_url(); ?>/js/plugin-updates.js?v=<?php echo YOURLS_VERSION; ?>" type="text/javascript"></script>

    <p><?php yourls_e( 'If something goes wrong after you activate a plugin and you cannot use YOURLS or access this page, simply rename or delete its directory, or rename the plugin file to something different than <code>plugin.php</code>.' ); ?></p>

    <h3><?php yourls_e( 'More plugins' ); ?></h3>

    <p><?php yourls_e( 'For more plugins, head to the official <a href="http://yourls.org/awesome">Plugin list</a>.' ); ?></p>
    </main>

<?php yourls_html_footer(); ?>
