<?php

/**
 * Manage Plugins list pagination helpers
 */
#[\PHPUnit\Framework\Attributes\Group('plugins')]
class PluginListTest extends PHPUnit\Framework\TestCase {

    /**
     * Default page size is 20 and stays inside 1..100
     */
    public function test_default_per_page() {
        $this->assertSame( 20, yourls_plugin_list_default_per_page() );
    }

    /**
     * Invalid page numbers are rejected
     */
    public function test_invalid_paged_falls_back() {
        $_GET['paged'] = 'abc';
        $params = yourls_plugin_list_params();
        $this->assertTrue( $params['paged_invalid'] );
        $this->assertSame( 1, $params['paged'] );

        $_GET['paged'] = '0';
        $params = yourls_plugin_list_params();
        $this->assertTrue( $params['paged_invalid'] );

        $_GET['paged'] = array( '2' );
        $params = yourls_plugin_list_params();
        $this->assertTrue( $params['paged_invalid'] );

        unset( $_GET['paged'] );
    }

    /**
     * Search and status filters reset through query args
     */
    public function test_query_args_keep_search_and_filter() {
        $params = array(
            'search'  => 'cache',
            'show'    => 'active',
            'perpage' => 20,
            'paged'   => 2,
        );
        $args = yourls_plugin_list_query_args( $params );
        $this->assertSame( 'cache', $args['search'] );
        $this->assertSame( 'active', $args['show'] );
        $this->assertSame( 2, $args['paged'] );
        $this->assertSame( 20, $args['perpage'] );
    }

    /**
     * Per-page values are limited to the chooser sizes
     */
    public function test_normalize_per_page() {
        $this->assertSame( array( 10, 20, 50, 100 ), yourls_plugin_list_allowed_per_pages() );
        $this->assertSame( 10, yourls_plugin_list_normalize_per_page( 10 ) );
        $this->assertSame( 100, yourls_plugin_list_normalize_per_page( 100 ) );
        $this->assertSame( 20, yourls_plugin_list_normalize_per_page( 15 ) );
        $this->assertSame( 20, yourls_plugin_list_normalize_per_page( 'x' ) );
    }

    /**
     * Pagination slices and clamps a page past the end
     */
    public function test_paginate_clamps_and_slices() {
        $plugins = array();
        for ( $i = 1; $i <= 25; $i++ ) {
            $plugins[ 'plugin-' . $i . '/plugin.php' ] = array( 'Plugin Name' => 'Plugin ' . $i );
        }
        $params = array(
            'search'  => '',
            'show'    => 'all',
            'perpage' => 20,
            'paged'   => 9,
        );
        $page = yourls_plugin_list_paginate( $plugins, $params );
        $this->assertSame( 2, $page['params']['paged'] );
        $this->assertSame( 2, $page['total_pages'] );
        $this->assertSame( 5, count( $page['plugins'] ) );
        $this->assertSame( 21, $page['from'] );
        $this->assertSame( 25, $page['to'] );
    }

    /**
     * An empty last page does not fatal
     */
    public function test_empty_list_paginate() {
        $page = yourls_plugin_list_paginate( array(), array(
            'search'  => 'missing',
            'show'    => 'all',
            'perpage' => 20,
            'paged'   => 4,
        ) );
        $this->assertSame( array(), $page['plugins'] );
        $this->assertSame( 1, $page['params']['paged'] );
        $this->assertSame( 0, $page['total'] );
        $this->assertSame( 0, $page['from'] );
        $this->assertSame( 0, $page['to'] );
    }

    /**
     * Search matches plugin name and folder
     */
    public function test_search_filter() {
        $plugins = array(
            'cache-stat/plugin.php' => array(
                'Plugin Name' => 'Cache stat pages',
                'Description' => 'Cache statistics',
                'Author'      => 'Ozh',
                'Version'     => '1.0',
            ),
            'sample-plugin/plugin.php' => array(
                'Plugin Name' => 'Sample Plugin',
                'Description' => 'Example',
                'Author'      => 'Ozh',
                'Version'     => '1.0',
            ),
        );
        $filtered = yourls_plugin_list_filter( $plugins, array(
            'search' => 'cache',
            'show'   => 'all',
        ) );
        $this->assertCount( 1, $filtered );
        $this->assertArrayHasKey( 'cache-stat/plugin.php', $filtered );
    }
}
