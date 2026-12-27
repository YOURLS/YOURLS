<?php
/**
 * Manage Plugins rows-per-page helpers.
 *
 * @since 1.10.7
 */

if ( !defined( 'YOURLS_ABSPATH' ) ) {
    die();
}

/**
 * Allowed Manage Plugins page sizes for the per-page chooser.
 *
 * @since 1.10.7
 * @return array
 */
function yourls_plugin_list_allowed_per_pages(): array {
    $sizes = array( 10, 20, 50, 100 );
    $sizes = yourls_apply_filter( 'plugin_list_allowed_per_pages', $sizes );
    if ( !is_array( $sizes ) || !$sizes ) {
        return array( 10, 20, 50, 100 );
    }
    $clean = array();
    foreach ( $sizes as $size ) {
        $size = (int) $size;
        if ( $size > 0 && !in_array( $size, $clean, true ) ) {
            $clean[] = $size;
        }
    }
    return $clean ? $clean : array( 10, 20, 50, 100 );
}

/**
 * Accept only a listed page size. Invalid values fall back to the default.
 *
 * @since 1.10.7
 * @param mixed $value Requested page size
 * @return int
 */
function yourls_plugin_list_normalize_per_page( $value ): int {
    $default = yourls_plugin_list_default_per_page();
    if ( !in_array( $default, yourls_plugin_list_allowed_per_pages(), true ) ) {
        $default = 20;
    }
    if ( !is_numeric( $value ) ) {
        return $default;
    }
    $value = (int) $value;
    if ( in_array( $value, yourls_plugin_list_allowed_per_pages(), true ) ) {
        return $value;
    }
    return $default;
}

/**
 * Remember the admin page size in a YOURLS option. The value is not a secret.
 *
 * @since 1.10.7
 * @param int $perpage Normalized page size
 * @return void
 */
function yourls_plugin_list_remember_per_page( int $perpage ): void {
    if ( !function_exists( 'yourls_get_option' ) || !function_exists( 'yourls_update_option' ) ) {
        return;
    }
    if ( !defined( 'YOURLS_ADMIN' ) || !YOURLS_ADMIN ) {
        return;
    }
    $perpage = yourls_plugin_list_normalize_per_page( $perpage );
    $stored  = yourls_get_option( 'yourls_plugin_list_perpage', 0 );
    if ( (int) $stored === $perpage ) {
        return;
    }
    yourls_update_option( 'yourls_plugin_list_perpage', $perpage );
}

/**
 * Print the Manage Plugins rows-per-page chooser.
 *
 * Changing the value resets to page 1 and keeps search and status filters.
 *
 * @since 1.10.7
 * @param array $params Plugin list params
 * @return void
 */
function yourls_plugin_list_per_page_html( array $params ): void {
    $base = yourls_admin_url( 'plugins.php' );
    ?>
    <form method="get" action="<?php echo yourls_esc_url( $base ); ?>" id="plugin_list_per_page">
        <?php if ( $params['search'] !== '' ) : ?>
        <input type="hidden" name="search" value="<?php echo yourls_esc_attr( $params['search'] ); ?>" />
        <?php endif; ?>
        <?php if ( $params['show'] !== 'all' ) : ?>
        <input type="hidden" name="show" value="<?php echo yourls_esc_attr( $params['show'] ); ?>" />
        <?php endif; ?>
        <input type="hidden" name="paged" value="1" />
        <label for="plugin_perpage_choice"><?php yourls_e( 'Rows per page' ); ?></label>
        <select name="perpage" id="plugin_perpage_choice" onchange="this.form.submit()">
            <?php foreach ( yourls_plugin_list_allowed_per_pages() as $size ) : ?>
            <option value="<?php echo (int) $size; ?>"<?php echo ( (int) $params['perpage'] === (int) $size ) ? ' selected="selected"' : ''; ?>><?php echo (int) $size; ?></option>
            <?php endforeach; ?>
        </select>
        <input type="submit" class="button" value="<?php echo yourls_esc_attr__( 'Show' ); ?>" />
    </form>
    <?php
}
