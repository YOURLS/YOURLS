<?php
/**
 * Manage Plugins list helpers: search, status filter, and pagination.
 *
 * The plugin list uses the query argument `paged`. It must not use `page`,
 * because `plugins.php?page=` already opens a plugin administration screen.
 *
 * @since 1.10.7
 */

/**
 * Default number of plugins shown on one Manage Plugins page.
 *
 * @since 1.10.7
 * @return int
 */
function yourls_plugin_list_default_per_page(): int {
    $per_page = (int) yourls_apply_filter( 'plugin_list_per_page', 20 );
    if ( $per_page < 1 ) {
        $per_page = 20;
    }
    if ( $per_page > 100 ) {
        $per_page = 100;
    }
    return $per_page;
}

/**
 * Read a scalar query value. Arrays and objects are rejected.
 *
 * @since 1.10.7
 * @param string $key Query argument name
 * @param mixed  $default Default when missing or invalid
 * @return mixed
 */
function yourls_plugin_list_request_value( string $key, $default = '' ) {
    if ( !isset( $_GET[ $key ] ) || is_array( $_GET[ $key ] ) || is_object( $_GET[ $key ] ) ) {
        return $default;
    }
    return $_GET[ $key ];
}

/**
 * Allowed status filters for the plugin list.
 *
 * @since 1.10.7
 * @return array
 */
function yourls_plugin_list_allowed_shows(): array {
    $shows = array( 'all', 'active', 'inactive' );
    if ( function_exists( 'yourls_plugin_updates_get' ) ) {
        $shows[] = 'updates';
    }
    $shows = yourls_apply_filter( 'plugin_list_allowed_shows', $shows );
    return is_array( $shows ) ? $shows : array( 'all', 'active', 'inactive' );
}

/**
 * Current plugin list view parameters from the query string.
 *
 * Invalid page numbers fall back to page 1. Pages past the end are clamped
 * later, after the filtered total is known.
 *
 * @since 1.10.7
 * @return array{search:string,show:string,perpage:int,paged:int,paged_invalid:bool}
 */
function yourls_plugin_list_params(): array {
    $search = trim( (string) yourls_plugin_list_request_value( 'search', '' ) );
    if ( function_exists( 'mb_substr' ) ) {
        $search = mb_substr( $search, 0, 200 );
    } else {
        $search = substr( $search, 0, 200 );
    }

    $show = strtolower( trim( (string) yourls_plugin_list_request_value( 'show', 'all' ) ) );
    if ( !in_array( $show, yourls_plugin_list_allowed_shows(), true ) ) {
        $show = 'all';
    }

    $perpage_raw = yourls_plugin_list_request_value( 'perpage', '' );
    $perpage     = yourls_plugin_list_default_per_page();
    if ( $perpage_raw !== '' && preg_match( '/^[0-9]+$/', (string) $perpage_raw ) ) {
        $perpage = (int) $perpage_raw;
        if ( $perpage < 1 ) {
            $perpage = yourls_plugin_list_default_per_page();
        }
        if ( $perpage > 100 ) {
            $perpage = 100;
        }
    }

    $paged_invalid = false;
    $paged         = 1;
    if ( isset( $_GET['paged'] ) ) {
        $paged_raw = yourls_plugin_list_request_value( 'paged', '' );
        if ( $paged_raw === '' || !preg_match( '/^[0-9]+$/', (string) $paged_raw ) || (int) $paged_raw < 1 ) {
            $paged_invalid = true;
            $paged         = 1;
        } else {
            $paged = (int) $paged_raw;
        }
    }

    return array(
        'search'        => $search,
        'show'          => $show,
        'perpage'       => $perpage,
        'paged'         => $paged,
        'paged_invalid' => $paged_invalid,
    );
}

/**
 * Query arguments that must survive pagination, search, and activation links.
 *
 * @since 1.10.7
 * @param array $params Plugin list params
 * @param array $extra Extra arguments to merge
 * @return array
 */
function yourls_plugin_list_query_args( array $params, array $extra = array() ): array {
    $args = array();
    if ( !empty( $params['search'] ) ) {
        $args['search'] = $params['search'];
    }
    if ( !empty( $params['show'] ) && $params['show'] !== 'all' ) {
        $args['show'] = $params['show'];
    }
    if ( !empty( $params['perpage'] ) && (int) $params['perpage'] !== yourls_plugin_list_default_per_page() ) {
        $args['perpage'] = (int) $params['perpage'];
    }
    if ( !empty( $params['paged'] ) && (int) $params['paged'] > 1 ) {
        $args['paged'] = (int) $params['paged'];
    }
    foreach ( $extra as $key => $value ) {
        if ( $value === '' || $value === null ) {
            unset( $args[ $key ] );
            continue;
        }
        $args[ $key ] = $value;
    }
    return $args;
}

/**
 * Build a Manage Plugins URL that keeps the current list view.
 *
 * @since 1.10.7
 * @param array $params Plugin list params
 * @param array $extra Extra query arguments
 * @return string
 */
function yourls_plugin_list_url( array $params, array $extra = array() ): string {
    $url = yourls_admin_url( 'plugins.php' );
    $args = yourls_plugin_list_query_args( $params, $extra );
    if ( $args ) {
        $url = yourls_add_query_arg( $args, $url );
    }
    return $url;
}

/**
 * Whether a plugin row matches the current search and status filter.
 *
 * @since 1.10.7
 * @param string $file Plugin basename
 * @param array  $plugin Plugin header data
 * @param array  $params Plugin list params
 * @return bool
 */
function yourls_plugin_list_matches( string $file, array $plugin, array $params ): bool {
    $active = yourls_is_active_plugin( $file );
    $show   = isset( $params['show'] ) ? (string) $params['show'] : 'all';

    if ( $show === 'active' && !$active ) {
        return false;
    }
    if ( $show === 'inactive' && $active ) {
        return false;
    }
    if ( $show === 'updates' ) {
        if ( !function_exists( 'yourls_plugin_updates_get' ) ) {
            return false;
        }
        $update = yourls_plugin_updates_get( $file, $plugin );
        if ( !isset( $update['status'] ) || $update['status'] !== 'update_available' ) {
            return false;
        }
    }

    $search = isset( $params['search'] ) ? trim( (string) $params['search'] ) : '';
    if ( $search === '' ) {
        return true;
    }

    $haystack = strtolower(
        $file . ' '
        . ( isset( $plugin['Plugin Name'] ) ? (string) $plugin['Plugin Name'] : '' ) . ' '
        . ( isset( $plugin['Description'] ) ? (string) $plugin['Description'] : '' ) . ' '
        . ( isset( $plugin['Author'] ) ? (string) $plugin['Author'] : '' ) . ' '
        . ( isset( $plugin['Version'] ) ? (string) $plugin['Version'] : '' )
    );
    $words = preg_split( '/\s+/', strtolower( $search ) );
    if ( !is_array( $words ) ) {
        return true;
    }
    foreach ( $words as $word ) {
        if ( $word === '' ) {
            continue;
        }
        if ( strpos( $haystack, $word ) === false ) {
            return false;
        }
    }
    return true;
}

/**
 * Filter a plugin list by search text and status.
 *
 * @since 1.10.7
 * @param array $plugins Plugins from yourls_get_plugins()
 * @param array $params Plugin list params
 * @return array
 */
function yourls_plugin_list_filter( array $plugins, array $params ): array {
    $filtered = array();
    foreach ( $plugins as $file => $plugin ) {
        if ( !is_array( $plugin ) ) {
            $plugin = array();
        }
        if ( yourls_plugin_list_matches( (string) $file, $plugin, $params ) ) {
            $filtered[ $file ] = $plugin;
        }
    }
    return $filtered;
}

/**
 * Count active and inactive plugins in a list.
 *
 * @since 1.10.7
 * @param array $plugins Plugin list
 * @return array{all:int,active:int,inactive:int}
 */
function yourls_plugin_list_counts( array $plugins ): array {
    $active = 0;
    foreach ( $plugins as $file => $plugin ) {
        if ( yourls_is_active_plugin( (string) $file ) ) {
            $active++;
        }
    }
    $all = count( $plugins );
    return array(
        'all'      => $all,
        'active'   => $active,
        'inactive' => $all - $active,
    );
}

/**
 * Slice a plugin list for the current page.
 *
 * An empty result or a page past the end never fatals: the last valid page
 * is returned, or an empty array when there are no plugins.
 *
 * @since 1.10.7
 * @param array $plugins Filtered plugin list
 * @param array $params Plugin list params, paged may be updated
 * @return array{plugins:array,params:array,total:int,total_pages:int,from:int,to:int}
 */
function yourls_plugin_list_paginate( array $plugins, array $params ): array {
    $total       = count( $plugins );
    $perpage     = isset( $params['perpage'] ) ? (int) $params['perpage'] : yourls_plugin_list_default_per_page();
    if ( $perpage < 1 ) {
        $perpage = yourls_plugin_list_default_per_page();
    }
    $total_pages = $total > 0 ? (int) ceil( $total / $perpage ) : 1;
    $paged       = isset( $params['paged'] ) ? (int) $params['paged'] : 1;
    if ( $paged < 1 ) {
        $paged = 1;
    }
    if ( $paged > $total_pages ) {
        $paged = $total_pages;
    }
    $params['paged']   = $paged;
    $params['perpage'] = $perpage;

    $offset = ( $paged - 1 ) * $perpage;
    $slice  = array_slice( $plugins, $offset, $perpage, true );
    if ( !is_array( $slice ) ) {
        $slice = array();
    }

    $from = $total > 0 ? $offset + 1 : 0;
    $to   = $total > 0 ? min( $offset + count( $slice ), $total ) : 0;

    return array(
        'plugins'     => $slice,
        'params'      => $params,
        'total'       => $total,
        'total_pages' => $total_pages,
        'from'        => $from,
        'to'          => $to,
    );
}

/**
 * Print search and status filters for Manage Plugins.
 *
 * Themes may hide this form and drive the same query arguments.
 *
 * @since 1.10.7
 * @param array $params Plugin list params
 * @param array $counts Counts for all, active, inactive
 * @return void
 */
function yourls_plugin_list_filters_html( array $params, array $counts ): void {
    $base = yourls_admin_url( 'plugins.php' );
    ?>
    <form method="get" action="<?php echo yourls_esc_url( $base ); ?>" id="plugin_list_filters">
        <label for="plugin_list_search"><?php yourls_e( 'Search plugins' ); ?></label>
        <input type="search" name="search" id="plugin_list_search" value="<?php echo yourls_esc_attr( $params['search'] ); ?>" maxlength="200" />
        <label for="plugin_list_show"><?php yourls_e( 'Show' ); ?></label>
        <select name="show" id="plugin_list_show">
            <option value="all"<?php echo $params['show'] === 'all' ? ' selected="selected"' : ''; ?>><?php echo yourls_esc_html( sprintf( yourls__( 'All (%s)' ), (int) $counts['all'] ) ); ?></option>
            <option value="active"<?php echo $params['show'] === 'active' ? ' selected="selected"' : ''; ?>><?php echo yourls_esc_html( sprintf( yourls__( 'Active (%s)' ), (int) $counts['active'] ) ); ?></option>
            <option value="inactive"<?php echo $params['show'] === 'inactive' ? ' selected="selected"' : ''; ?>><?php echo yourls_esc_html( sprintf( yourls__( 'Inactive (%s)' ), (int) $counts['inactive'] ) ); ?></option>
            <?php if ( in_array( 'updates', yourls_plugin_list_allowed_shows(), true ) ) : ?>
            <option value="updates"<?php echo $params['show'] === 'updates' ? ' selected="selected"' : ''; ?>><?php yourls_e( 'Updates' ); ?></option>
            <?php endif; ?>
        </select>
        <?php if ( (int) $params['perpage'] !== yourls_plugin_list_default_per_page() ) : ?>
        <input type="hidden" name="perpage" value="<?php echo (int) $params['perpage']; ?>" />
        <?php endif; ?>
        <input type="hidden" name="paged" value="1" />
        <input type="submit" class="button" value="<?php echo yourls_esc_attr__( 'Filter' ); ?>" />
    </form>
    <?php
}

/**
 * Print First, Previous, page numbers, Next, Last, and Go to page.
 *
 * @since 1.10.7
 * @param array $params Plugin list params
 * @param int   $total_pages Total pages
 * @param int   $from First item number on this page
 * @param int   $to Last item number on this page
 * @param int   $total Filtered plugin count
 * @return void
 */
function yourls_plugin_list_pagination_html( array $params, int $total_pages, int $from, int $to, int $total ): void {
    $paged = (int) $params['paged'];
    if ( $total_pages < 1 ) {
        $total_pages = 1;
    }
    ?>
    <div id="plugin_pagination_wrap"
         data-total="<?php echo (int) $total; ?>"
         data-paged="<?php echo (int) $paged; ?>"
         data-total-pages="<?php echo (int) $total_pages; ?>"
         data-show="<?php echo yourls_esc_attr( $params['show'] ); ?>"
         data-search="<?php echo yourls_esc_attr( $params['search'] ); ?>"
         data-perpage="<?php echo (int) $params['perpage']; ?>">
        <p class="plugin_pagination_status">
            <?php
            if ( $total > 0 ) {
                echo yourls_esc_html( sprintf( yourls__( 'Showing %1$s to %2$s of %3$s plugins' ), $from, $to, $total ) );
            } else {
                yourls_e( 'No plugins found.' );
            }
            ?>
        </p>
        <?php if ( $total_pages > 1 ) : ?>
        <div id="pagination">
            <span class="navigation">
                <span class="nav_total"><?php echo yourls_esc_html( sprintf( yourls_n( '1 page', '%s pages', $total_pages ), $total_pages ) ); ?></span>
                <?php
                if ( $paged > 1 ) {
                    $first = yourls_plugin_list_url( $params, array( 'paged' => 1 ) );
                    $prev  = yourls_plugin_list_url( $params, array( 'paged' => $paged - 1 ) );
                    echo '<span class="nav_link nav_first"><a href="' . yourls_esc_url( $first ) . '" title="' . yourls_esc_attr__( 'Go to First Page' ) . '">' . yourls__( '&laquo; First' ) . '</a></span>';
                    echo '<span class="nav_link nav_prev"><a href="' . yourls_esc_url( $prev ) . '" title="' . yourls_esc_attr__( 'Go to Previous Page' ) . '">' . yourls_esc_html__( 'Previous' ) . '</a></span>';
                }

                $p_start = max( min( $total_pages - 4, $paged - 2 ), 1 );
                $p_end   = min( max( 5, $paged + 2 ), $total_pages );
                for ( $i = $p_start; $i <= $p_end; $i++ ) {
                    if ( $i === $paged ) {
                        echo '<span class="nav_link nav_current">' . (int) $i . '</span>';
                    } else {
                        $link = yourls_plugin_list_url( $params, array( 'paged' => $i ) );
                        echo '<span class="nav_link nav_goto"><a href="' . yourls_esc_url( $link ) . '" title="' . yourls_esc_attr( sprintf( yourls__( 'Page %s' ), $i ) ) . '">' . (int) $i . '</a></span>';
                    }
                }

                if ( $paged < $total_pages ) {
                    $next = yourls_plugin_list_url( $params, array( 'paged' => $paged + 1 ) );
                    $last = yourls_plugin_list_url( $params, array( 'paged' => $total_pages ) );
                    echo '<span class="nav_link nav_next"><a href="' . yourls_esc_url( $next ) . '" title="' . yourls_esc_attr__( 'Go to Next Page' ) . '">' . yourls_esc_html__( 'Next' ) . '</a></span>';
                    echo '<span class="nav_link nav_last"><a href="' . yourls_esc_url( $last ) . '" title="' . yourls_esc_attr__( 'Go to Last Page' ) . '">' . yourls__( 'Last &raquo;' ) . '</a></span>';
                }
                ?>
            </span>
        </div>
        <form method="get" action="<?php echo yourls_esc_url( yourls_admin_url( 'plugins.php' ) ); ?>" id="plugin_goto_page">
            <?php
            if ( $params['search'] !== '' ) {
                echo '<input type="hidden" name="search" value="' . yourls_esc_attr( $params['search'] ) . '" />';
            }
            if ( $params['show'] !== 'all' ) {
                echo '<input type="hidden" name="show" value="' . yourls_esc_attr( $params['show'] ) . '" />';
            }
            if ( (int) $params['perpage'] !== yourls_plugin_list_default_per_page() ) {
                echo '<input type="hidden" name="perpage" value="' . (int) $params['perpage'] . '" />';
            }
            ?>
            <label for="plugin_goto_paged"><?php yourls_e( 'Go to page' ); ?></label>
            <input type="number" name="paged" id="plugin_goto_paged" min="1" max="<?php echo (int) $total_pages; ?>" value="<?php echo (int) $paged; ?>" required="required" />
            <input type="submit" class="button" value="<?php echo yourls_esc_attr__( 'Go' ); ?>" />
        </form>
        <?php endif; ?>
    </div>
    <?php
}
