<?php

/**
 * Main API Output tests (content and headers sent)
 *
 * @since 0.1
 */
#[\PHPUnit\Framework\Attributes\Group('API')]
class OutputTest extends PHPUnit\Framework\TestCase {

    protected $header_content;

    protected $header_status;

    protected function tearDown(): void {
        yourls_remove_all_actions( 'content_type_header' );
        yourls_remove_all_actions( 'status_header' );
    }

    /**
     * Check that yourls_api_output selectively echoes or returns content
     *
     * @since 0.1
     */
    public function test_output_return_or_echo() {
        $content = array( 'simple' => 'test' );

        // return
        $this->assertSame( 'test', yourls_api_output( 'simple', $content, false, false ) );
        // echo
        $this->expectOutputString( 'test' );
        yourls_api_output( 'simple', $content, false );
    }

    public function get_content_header( $args ) {
        $this->header_content = $args[0];
    }

    public function get_status_header( $args ) {
        $this->header_status = $args[0];
    }

    /**
     * Provide API output mode and the associated expected content-type header
     */
    public static function API_type(): \Iterator
    {
        yield array( 'xml',      'application/xml' );
        yield array( 'json',     'application/json' );
        yield array( 'jsonp',    'application/javascript' );
        yield array( 'simple',   'text/plain' );
        yield array( rand_str(), 'text/plain' );
    }

    /**
     * Check that yourls_api_output selectively sends expected content-type headers
     *
     * @since 0.1
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('API_type')]
    public function test_output_content_headers( $type, $expected_header ) {
        yourls_add_action( 'content_type_header', array( $this, 'get_content_header' ) );
        yourls_add_action( 'status_header', array( $this, 'get_status_header' ) );

        $content = array( 'hello' => 'test' );
        $result  = yourls_api_output( $type, $content, true, false );

        $this->assertSame( $expected_header, $this->header_content );
    }

    /**
     * Provide mocked API output and the expected status codes
     */
    public static function status_code(): \Iterator {
        $success_code = mt_rand( 1, 10 );
        $error_code   = mt_rand( 1, 10 );

        $content_success = array( 'statusCode'    => $success_code );
        $content_error   = array( 'errorCode'     => $error_code );
        $content_random  = array( 'thereIsNoCode' => rand_str() );
        yield array( $content_success, $success_code );
        yield array( $content_error,   $error_code );
        yield array( $content_random,  200 );
    }

    /**
     * Check that yourls_api_output status header
     *
     * @since 0.1
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('status_code')]
    public function test_output_status_headers( $content, $expected_status ) {
        yourls_add_action( 'status_header', array( $this, 'get_status_header' ) );

        $result  = yourls_api_output( 'simple', $content, true, false );

        $this->assertSame( $expected_status, $this->header_status );
    }

    /**
     * Provide array keys that ArrayToXml would read as directives
     */
    public static function xml_directives(): \Iterator {
        $script = '<script xmlns="http://www.w3.org/1999/xhtml">alert(1)</script>';
        yield array( array( '_mixed' => $script ) );
        yield array( array( '@mixed' => $script ) );
        yield array( array( '_cdata' => $script ) );
        yield array( array( '_comment' => '--><script>alert(1)</script>' ) );
        yield array( array( '_attributes' => array( 'onload' => 'alert(1)' ) ) );
        yield array( array( '__custom:script' => 'alert(1)' ) );
    }

    /**
     * Check that XML output does not include the callback, even crafted as an array of directives
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('xml_directives')]
    public function test_xml_output_drops_callback( $callback ) {
        $content = array( 'message' => 'hello', 'callback' => $callback );
        $result  = yourls_api_output( 'xml', $content, false, false );

        $this->assertStringContainsString( '<message>hello</message>', $result );
        $this->assertStringNotContainsString( 'callback', $result );
        $this->assertStringNotContainsString( 'alert', $result );
    }

    /**
     * Check that reserved keys are removed at any depth before XML encoding
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('xml_directives')]
    public function test_xml_encode_removes_reserved_keys( $directive ) {
        $content = array(
            'message' => $directive + array( 'keep' => 'me' ),
            'nested'  => array( 'deeper' => $directive ),
        );
        $result  = yourls_xml_encode( $content );

        $this->assertStringContainsString( '<keep>me</keep>', $result );
        $this->assertStringNotContainsString( 'alert', $result );
    }

    /**
     * Check that regular data, including numeric keys, survives XML encoding
     */
    public function test_xml_encode_keeps_regular_data() {
        $content = array( 'link_1' => array( 'url' => 'https://example.com/?a=1&b=<2>' ), 'list' => array( 'a', 'b' ) );
        $result  = yourls_xml_encode( $content );

        $this->assertStringContainsString( '<link_1><url>https://example.com/?a=1&amp;b=&lt;2&gt;</url></link_1>', $result );
        $this->assertStringContainsString( '<list>a</list><list>b</list>', $result );
    }

    /**
     * Check that a JSONP callback that is not a string is rejected
     */
    public function test_jsonp_rejects_array_callback() {
        $content = array( 'message' => 'hello', 'callback' => array( 'foo' => 'bar' ) );
        $result  = yourls_api_output( 'jsonp', $content, false, false );

        $this->assertSame( '{"errorCode":"400","error":"Invalid callback parameter"}', $result );
    }

    /**
     * Check that a valid JSONP callback is still used
     */
    public function test_jsonp_valid_callback() {
        $content = array( 'message' => 'hello', 'callback' => 'myFunc' );
        $result  = yourls_api_output( 'jsonp', $content, false, false );

        $this->assertSame( 'myFunc({"message":"hello","callback":"myFunc"})', $result );
    }

    /**
     * Check that simple output ignores a non scalar 'simple' value
     */
    public function test_simple_output_non_scalar() {
        $content = array( 'simple' => array( 'foo' ) );

        $this->assertSame( '', yourls_api_output( 'simple', $content, false, false ) );
    }

}
