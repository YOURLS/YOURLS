<?php

/**
 * Formatting functions for URLs
 */
#[\PHPUnit\Framework\Attributes\Group('formatting')]
#[\PHPUnit\Framework\Attributes\Group('url')]
#[\PHPUnit\Framework\Attributes\Group('idn')]
class URLTest extends PHPUnit\Framework\TestCase {

    protected $backup_server;

    protected function setUp(): void {
        $this->backup_server = $_SERVER;
    }

    protected function tearDown(): void {
        yourls_remove_filter( 'is_ssl', 'yourls_return_true' );
        yourls_remove_filter( 'is_ssl', 'yourls_return_false' );
        yourls_remove_all_filters( 'is_ssl' );
        yourls_remove_all_filters( 'is_allowed_protocol' );
        $_SERVER = $this->backup_server;
    }

    /**
     * List of schemes to test. Structure: array( string to test, expected scheme )
     */
    static function list_of_schemes(): \Iterator
    {
        yield array( 'example:80/blah'             , 'example:' );
        yield array( 'example.com/blah'            , '' );
        yield array( 'example.com:80/blah'         , 'example.com:' );
        yield array( 'scheme://example.com:80/blah', 'scheme://' );
        yield array( 'scheme:example.com'          , 'scheme:' );
        yield array( 'scheme:/example.com:80/hey'  , 'scheme:' );
        yield array( 'scheme:/example:80/hey'      , 'scheme:' );
        yield array( 'scheme://example'            , 'scheme://' );
        yield array( 'scheme:///example'           , 'scheme://' );
        yield array( 'scheme+bleh:example'         , 'scheme+bleh:' );
        yield array( 'scheme :example'             , '' );
        yield array( 'scheme+bleh : example'       , '' );
        yield array( 'scheme45:example'            , 'scheme45:' );
        yield array( '45scheme:example'            , '' );
        yield array( 'scheme+-.1337:example'       , 'scheme+-.1337:' );
        yield array( '+scheme:example'             , '' );
        yield array( 'scheme'                      , '' );
    }

    /**
     * Correctly get protocols
     *
     * @since 0.1
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_schemes')]
    function test_correcttly_get_protocols( $test_this, $expected ) {
        $this->assertSame( yourls_get_protocol( $test_this ), $expected );
    }


    /**
     * List of valid URLs that should not be changed when sanitized
     */
    static function list_of_valid_URLs(): \Iterator
    {
        yield array( 'http://example.com' );
        yield array( 'http://example.com/' );
        yield array( 'http://ozh@example.com/' );
        yield array( 'http://example.com/?@OMG' );
        // #1890
        yield array( 'http://ozh@example.com#BLAH' );
        yield array( 'http://Ozh:Password@example.com/' );
        yield array( 'http://Ozh:Password@example.com#OMG' );
        yield array( 'http://Ozh:Password@example.com:1337/' );
        yield array( 'http://Ozh:Password@example.com:1337#OMG' );
        yield array( 'http://Ozh:Password@example.com/hey@ho' );
        yield array( 'http://username:password@example.com:8042/over/there/index.dtb?type=animal&name=narwhal#nose:@:@' );
        yield array( 'mailto:ozh@ozh.org' );
        yield array( 'http://example.com/?watchtheallowedcharacters-~+_.#=&;,/:%!*stay' );
        yield array( 'http://example.com/search.php?search=(amistillhere)' );
        yield array( 'http://example.com/?test=%2812345%29abcdef[gh]' );
        yield array( 'http://example.com/?test=(12345)abcdef[gh]' );
        yield array( 'http://[0:0:0:0:0:0:0:1]/' );
        yield array( 'http://[2001:db8:1f70::999:de8:7648:6e8]:100/' );
        yield array( 'http://example.com/?req=http;//blah' );
        //
        yield array( 'relative' );
        yield array( 'Relative/path/' );
        yield array( 'relative/Path/#yes' );
        yield array( '/absolute' );
        yield array( '/Absolute/Path/' );
        yield array( '/absolute/path/?omg#also' );
        yield array( 'http://académie-française.fr' );
        yield array( 'http://www.طارق.net/طارق?hello=%2B' );
        yield array( 'http://%d8%b7%d8%a7%d8%b1%d9%82.net/' );
        // Backslashes should be preserved in URL fragments and queries
        yield array( 'https://example.com/path?q=a\\b\\c#x\\y\\z' );
        yield array( 'https://example.com/path?q=a\\b\\c' );
        yield array( 'https://example.com/path#x\\y\\z' );
        yield array( 'https://example.com/path#x\\y\\z?a\\b\\c' );
        yield array( 'mailto:ozh@ozh.ozh?subject=hello\\world&body=this%20is%20%a%20#fragment' );
        // Preserve backslashes in JSON-like fragment (regression for issue #3802)
        yield array( 'https://terminal.jcubic.pl/404#[[0,1,%22jargon%20\\%22Don%27t%20do%20that%20then!\\%22%22]]' );
    }

    /**
     * Test that valid URLs are not modified
     *
     * @since 0.1
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_valid_URLs')]
    function test_valid_urls( $url ) {
        $this->assertEquals( $url, yourls_sanitize_url( $url ) );
    }

    /**
     * URL with spaces
     *
     * @since 0.1
     */
    function test_url_with_spaces() {
        $this->assertEquals( 'http://example.com/HelloWorld', yourls_sanitize_url( 'http://example.com/Hello World' ) );
        $this->assertEquals( 'http://example.com/Hello%20World', yourls_sanitize_url( 'http://example.com/Hello%20World' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url( 'http://example.com/ ' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url( ' http://example.com/' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url( ' http://example.com/ ' ) );
    }

    /**
     * URL with bad chars
     *
     * @since 0.1
     */
    function test_url_with_bad_characters() {
        // regular sanitize leaves %0A & %0D alone
        $this->assertEquals( 'http://example.com/keep%0Dlinefeed%0A', yourls_sanitize_url( 'http://example.com/keep%0Dlinefeed%0A' ) );
        $this->assertEquals( 'http://example.com/%0%0%0DAD', yourls_sanitize_url( 'http://example.com/%0%0%0DAD' ) );

        // sanitize with anti CRLF
        $this->assertEquals( 'http://example.com/watchthelinefeedgo', yourls_sanitize_url_safe( 'http://example.com/watchthelinefeed%0Ago' ) );
        $this->assertEquals( 'http://example.com/watchthelinefeedgo', yourls_sanitize_url_safe( 'http://example.com/watchthelinefeed%0ago' ) );
        $this->assertEquals( 'http://example.com/watchthecarriagereturngo', yourls_sanitize_url_safe( 'http://example.com/watchthecarriagereturn%0Dgo' ) );
        $this->assertEquals( 'http://example.com/watchthecarriagereturngo', yourls_sanitize_url_safe( 'http://example.com/watchthecarriagereturn%0dgo' ) );

        //Nesting Checks
        $this->assertEquals( 'http://example.com/watchthecarriagereturngo', yourls_sanitize_url_safe( 'http://example.com/watchthecarriagereturn%0%0ddgo' ) );
        $this->assertEquals( 'http://example.com/watchthecarriagereturngo', yourls_sanitize_url_safe( 'http://example.com/watchthecarriagereturn%0%0DDgo' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url_safe( 'http://example.com/%0%0%0DAD' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url_safe( 'http://example.com/%0%0%0ADA' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url_safe( 'http://example.com/%0%0%0DAd' ) );
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url_safe( 'http://example.com/%0%0%0ADa' ) );

        // Backslash tests
        $this->assertEquals( 'http://example.com/', yourls_sanitize_url_safe( 'http://exa\\mple.com/' ) );
        $this->assertEquals( 'http://example.com/testingtesting', yourls_sanitize_url_safe( 'http://example.com/testing\\testing' ) );
        $this->assertEquals( 'http://example.com/testingtesting?query=param\\test', yourls_sanitize_url_safe( 'http://example.com/testing\\testing?query=param\\test' ) );
        $this->assertEquals( 'http://example.com/testingtesting?query=param\\test#hash', yourls_sanitize_url_safe( 'http://example.com/testing\\testing?query=param\\test#hash' ) );
        $this->assertEquals( 'http://example.com/testingtesting#hash\\hash', yourls_sanitize_url_safe( 'http://example.com/testing\\testing#hash\\hash' ) );
    }

    /**
     * Test valid, missing and fake protocols
     *
     * @since 0.1
     */
    function test_url_with_protocols() {
        $this->assertEquals( 'http://example.com', yourls_sanitize_url( 'http://example.com' ) );
        $this->assertEquals( 'example.php', yourls_sanitize_url( 'example.php' ) );
        $this->assertEquals( '', yourls_sanitize_url( 'htttp://example.com' ) );
        $this->assertEquals( 'mailto:ozh@ozh.org', yourls_sanitize_url( 'mailto:ozh@ozh.org' ) );
        // play with allowed protocols
        $this->assertEquals( '', yourls_sanitize_url( 'nasty://example.com/' ) );
        $this->assertEquals( 'nasty://example.com/', yourls_sanitize_url( 'nasty://example.com/', array('nasty://') ) );
        global $yourls_allowedprotocols;
        $yourls_allowedprotocols[] = 'evil://';
        $this->assertEquals( 'evil://example.com', yourls_sanitize_url( 'evil://example.com' ) );
        $yourls_allowedprotocols = yourls_kses_allowed_protocols();
    }

    /**
     * Schemes hidden behind HTML character references or ignored characters
     */
    static function list_of_entity_encoded_schemes(): \Iterator
    {
        yield 'numeric entity'           => array( 'javascript&#58;alert(1)' );
        yield 'padded numeric entity'    => array( 'javascript&#058;alert(1)' );
        yield 'hex entity'               => array( 'javascript&#x3a;alert(1)' );
        yield 'uppercase hex entity'     => array( 'javascript&#X3A;alert(1)' );
        yield 'entities in scheme name'  => array( '&#x6a;avascript&#x3a;alert(1)' );
        yield 'numeric entity in scheme' => array( '&#106;avascript&#58;alert(1)' );
        yield 'entity in scheme only'    => array( '&#106;avascript:alert(1)' );
        yield 'padded entity in scheme'  => array( '&#0000106;avascript:alert(1)' );
        yield 'entity in data scheme'    => array( '&#100;ata:text/html,alert(1)' );
        yield 'numeric, no semicolon'    => array( 'javascript&#58alert(1)' );
        yield 'hex, no semicolon'        => array( '&#x6a&#x61vascript:alert(1)' );
        yield 'tab entity in scheme'     => array( 'java&#x09;script:alert(1)' );
        yield 'newline entity in scheme' => array( 'java&NewLine;script:alert(1)' );
        yield 'named colon entity'       => array( 'javascript&colon;alert(1)' );
        yield 'leading space entity'     => array( '&#32;javascript:alert(1)' );
        yield 'data scheme'              => array( 'data&#58;text/html,alert(1)' );
        yield 'CR entity in scheme'      => array( 'java&#13;script:alert(1)' );
        yield 'padded CR entity'         => array( 'java&#0000013;script:alert(1)' );
        yield 'CR hex entity in scheme'  => array( 'java&#x0D;script:alert(1)' );
        yield 'lowercase CR hex entity'  => array( 'java&#xd;script:alert(1)' );
        yield 'leading CR entity'        => array( '&#13;javascript:alert(1)' );
        yield 'leading C0 entity'        => array( '&#1;javascript:alert(1)' );
        yield 'leading C0 hex entity'    => array( '&#x1F;javascript:alert(1)' );
        yield 'VT entity in scheme'      => array( 'java&#11;script:alert(1)' );
        yield 'DEL entity in scheme'     => array( 'java&#127;script:alert(1)' );
    }

    /**
     * Entity-encoded schemes are rejected, for storage and for display
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_entity_encoded_schemes')]
    function test_entity_encoded_scheme_is_rejected( $url ) {
        $this->assertSame( '', yourls_sanitize_url( $url ) );
        $this->assertSame( '', yourls_esc_url( $url ) );
    }

    /**
     * Strings without a scheme, which become one after display escaping
     */
    static function list_of_schemes_created_by_display_escaping(): \Iterator
    {
        yield 'NUL entity in scheme'     => array( 'javas&#0;cript:alert(1)' );
        yield 'NUL hex entity in scheme' => array( 'javas&#x0;cript:alert(1)' );
        yield 'escaped numeric entity'   => array( 'javascript&amp;#58;alert(1)' );
        yield 'escaped hex entity'       => array( 'javascript&amp;#x3a;alert(1)' );
        yield 'C1 entity in scheme'      => array( 'java&#128;script:alert(1)' );
        yield 'C1 hex entity in scheme'  => array( 'java&#x9D;script:alert(1)' );
    }

    /**
     * Display escaping cannot output a URL with a disallowed scheme: the URL is either
     * rejected, or its references are disarmed so that a browser sees no scheme
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_schemes_created_by_display_escaping')]
    function test_scheme_created_by_display_escaping_is_rejected( $url ) {
        foreach ( array( yourls_esc_url( $url ), yourls_esc_url( yourls_sanitize_url_safe( $url ) ) ) as $escaped ) {
            $this->assertSame( '', yourls_get_protocol( yourls_decode_url_for_protocol_check( $escaped ) ) );
        }
    }

    /**
     * NUL references are disarmed, not removed
     */
    function test_nul_reference_is_disarmed() {
        $this->assertSame( 'javas&#038;#0;cript:alert(1)', yourls_esc_url( 'javas&#0;cript:alert(1)' ) );
        $this->assertSame( 'javas&#038;#x0;cript:alert(1)', yourls_esc_url( 'javas&#x0;cript:alert(1)' ) );
    }

    /**
     * A reference escaped twice cannot make a scheme
     */
    function test_escaped_reference_in_scheme_is_rejected() {
        $this->assertSame( '', yourls_esc_url( 'javascript&amp;#58;alert(1)' ) );
        $this->assertSame( '', yourls_esc_url( 'javascript&amp;#x3a;alert(1)' ) );
    }

    /**
     * Character references outside the scheme don't make a valid URL rejected
     */
    function test_entity_outside_scheme_is_kept() {
        $this->assertSame( 'http://example.com/a&#58;b', yourls_sanitize_url( 'http://example.com/a&#58;b' ) );
        $this->assertSame( 'http://example.com/?a=1&#38;b=2', yourls_sanitize_url( 'http://example.com/?a=1&#38;b=2' ) );
        $this->assertSame( 'http://example.com/?a=1&#038;b=2', yourls_esc_url( 'http://example.com/?a=1&b=2' ) );
        $this->assertSame( 'example.com/page&#58;1', yourls_sanitize_url( 'example.com/page&#58;1' ) );
    }

    /**
     * Decoding is done once, like a browser does
     */
    function test_decode_url_for_protocol_check() {
        $this->assertSame( 'javascript:alert(1)', yourls_decode_url_for_protocol_check( 'javascript&#58;alert(1)' ) );
        $this->assertSame( 'javascript:alert(1)', yourls_decode_url_for_protocol_check( 'javascript&#58alert(1)' ) );
        $this->assertSame( 'javascript:alert(1)', yourls_decode_url_for_protocol_check( ' &#9;java&#x0A;script&colon;alert(1)' ) );
        $this->assertSame( 'javascript&#58;alert(1)', yourls_decode_url_for_protocol_check( 'javascript&#38;#58;alert(1)' ) );
        $this->assertSame( 'http://example.com/', yourls_decode_url_for_protocol_check( 'http://example.com/' ) );
        $this->assertSame( 'javascript:alert(1)', yourls_decode_url_for_protocol_check( 'java&#13;script:alert(1)' ) );
        $this->assertSame( 'javascript:alert(1)', yourls_decode_url_for_protocol_check( '&#x1;java&#x0d;script:alert(1)' ) );
    }

    /**
     * Numeric references are decoded as a browser does
     */
    static function list_of_numeric_references(): \Iterator
    {
        // NUL
        yield 'NUL'                          => array( '#0', "\u{FFFD}" );
        yield 'NUL hex'                      => array( '#x0', "\u{FFFD}" );
        yield 'NUL, zeros only'              => array( '#0000', "\u{FFFD}" );
        // C0 controls, space, delete
        yield 'C0 control'                   => array( '#1', "\x01" );
        yield 'carriage return'              => array( '#13', "\r" );
        yield 'carriage return hex'          => array( '#x0D', "\r" );
        yield 'last C0 control'              => array( '#x1F', "\x1F" );
        yield 'space'                        => array( '#32', ' ' );
        yield 'delete'                       => array( '#127', "\x7F" );
        yield 'delete hex'                   => array( '#x7F', "\x7F" );
        // ASCII
        yield 'decimal'                      => array( '#58', ':' );
        yield 'padded decimal'               => array( '#0000058', ':' );
        yield 'hex'                          => array( '#x3a', ':' );
        yield 'uppercase hex'                => array( '#X3A', ':' );
        yield 'long zero padding'            => array( '#00000000000058', ':' );
        // C1 controls: returned as is, not remapped to Windows-1252 like a browser does
        yield 'first C1 control'             => array( '#128', "\u{80}" );
        yield 'C1 undefined in Windows-1252' => array( '#x81', "\u{81}" );
        yield 'last C1 control'              => array( '#x9F', "\u{9F}" );
        // Multibyte
        yield 'multibyte'                    => array( '#x20AC', "\u{20AC}" );
        // Surrogates and their bounds
        yield 'last before surrogates'       => array( '#xD7FF', "\u{D7FF}" );
        yield 'first surrogate'              => array( '#xD800', "\u{FFFD}" );
        yield 'last surrogate'               => array( '#xDFFF', "\u{FFFD}" );
        yield 'first after surrogates'       => array( '#xE000', "\u{E000}" );
        // Last code point and beyond
        yield 'last code point'              => array( '#x10FFFF', "\u{10FFFF}" );
        yield 'last code point, decimal'     => array( '#1114111', "\u{10FFFF}" );
        yield 'last code point, padded'      => array( '#x0010FFFF', "\u{10FFFF}" );
        yield 'out of range'                 => array( '#x110000', "\u{FFFD}" );
        yield 'out of range, decimal'        => array( '#1114112', "\u{FFFD}" );
        // Length limit
        yield '8 digits, out of range'       => array( '#99999999', "\u{FFFD}" );
        yield '8 hex digits, out of range'   => array( '#xFFFFFFFF', "\u{FFFD}" );
        yield '9 digits'                     => array( '#999999999', "\u{FFFD}" );
        yield 'very long'                    => array( '#99999999999999999999', "\u{FFFD}" );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_numeric_references')]
    function test_decode_numeric_reference_for_protocol_check( $ref, $expected ) {
        $this->assertSame( $expected, yourls_decode_numeric_reference_for_protocol_check( $ref ) );
    }

    /**
     * List of URLs with MiXeD CaSe to test. Structure: array( sanitized url, unsanitized url with mixed case )
     */
    static function list_of_mixed_case(): \Iterator
    {
        yield array( 'http://example.com'                               , 'http://example.com' );
        # normal, no trailing slash
        yield array( 'http://example.com/'                              , 'http://example.com/' );
        # normal, trailing slash
        yield array( 'http://example.com'                               , 'HTTP://example.com' );
        yield array( 'http://example.com'                               , 'Http://example.com' );
        yield array( 'http://example.com'                               , 'Http://ExAmPlE.com' );
        yield array( 'http://example.com/BLAH'                          , 'Http://ExAmPlE.com/BLAH' );
        yield array( 'http://http/HTTP?HTTP#HTTP'                       , 'HTTP://HTTP/HTTP?HTTP#HTTP' );
        yield array( 'http://example.com/?@BLaH'                        , 'Http://ExAmPlE.com/?@BLaH' );
        #1890
        yield array( 'http://example.com#BLAH'                          , 'Http://ExAmPlE.com#BLAH' );
        yield array( 'http://example.com#BLAH'                          , 'Http://@ExAmPlE.com#BLAH' );
        yield array( 'http://example.com#BLAH'                          , 'Http://:@ExAmPlE.com#BLAH' );
        yield array( 'http://example.com?BLAH'                          , 'Http://ExAmPlE.com?BLAH' );
        yield array( 'http://Ozh:Password@example.com:1337#OMG'         , 'http://Ozh:Password@Example.COM:1337#OMG' );
        yield array( 'http://User:PWd@example.com?User:PWd@Example.com' , 'http://User:PWd@Example.com?User:PWd@Example.com' );
        yield array( 'mailto:Ozh@Ozh.org?omg'                           , 'MAILTO:Ozh@Ozh.org?omg' );
        yield array( 'http://www.طارق.net/'                             , 'http://www.طارق.Net/' );
        yield array( 'http://académie-française.fr'                     , 'http://Académie-française.FR' );
    }

    /**
     * Protocol and domain with mixed case
     *
     * @since 0.1
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_mixed_case')]
    function test_url_with_protocol_case( $sanitized, $unsanitized ) {
        $this->assertEquals( $sanitized, yourls_sanitize_url( $unsanitized ) );
    }

    /**
     * List of URLs with IDN domain, and how YOURLS should sanitize them
     */
    static function list_of_IDN(): \Iterator
    {
        yield array( 'http://www.طارق.Net/Omgطارق'                  , 'http://www.طارق.net/Omgطارق' );
        yield array( 'http://xn--mgbuq0c.Net/Omgطارق'               , 'http://طارق.net/Omgطارق' );
        yield array( 'http://%d8%b7%d8%a7%d8%b1%d9%82.Net/Omgطارق'  , 'http://%d8%b7%d8%a7%d8%b1%d9%82.net/Omgطارق' );
        // طارق.net, urlencoded
        yield array( 'http://xn--p1ai.РФ'                           , 'http://рф.рф' );
        // lowercasing where applicable: РФ -> рф
        yield array( 'http://РФ.xn--p1ai/'                          , 'http://рф.рф/' );
        yield array( 'http://xn--p1ai.xn--p1ai'                     , 'http://рф.рф' );
    }

    /**
     * Protocol and domain with mixed case
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_IDN')]
    function test_url_with_IDN( $unsanitized, $sanitized ) {
        $this->assertEquals( $sanitized, yourls_sanitize_url( $unsanitized ) );
    }

    /**
     * List of URLS and expected matches whether we're on SSL or not.
     * Structure: array(original URL, expected URL if we're on HTTP, expected URL if we're on HTTPS)
     */
    static function list_of_urls_with_and_without_https(): \Iterator
    {
        yield array( 'http://omg',         'http://omg',        'https://omg' );
        yield array( 'https://omg',        'https://omg',       'https://omg' );
        yield array( 'http://omg?http',    'http://omg?http',   'https://omg?http' );
        yield array( 'https://omg?http',   'https://omg?http',  'https://omg?http' );
        yield array( 'omg?http://bleh',    'omg?http://bleh',   'omg?http://bleh' );
        yield array( 'omg?https://bleh',   'omg?https://bleh',  'omg?https://bleh' );
        yield array( 'http',               'http',              'http' );
        yield array( 'https',              'https',             'https' );
        yield array( 'http://https',       'http://https',      'https://https' );
        yield array( 'https://https',      'https://https',     'https://https' );
    }
    /**
     * Test matching protocol with no SSL
     *
     * Feed URL and return a result that matches "http"
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_urls_with_and_without_https')]
    function test_matching_protocols_with_no_ssl( $url, $without_ssl, $with_ssl ) {
        yourls_add_filter('is_ssl', 'yourls_return_false');
        $this->assertEquals( $without_ssl, yourls_match_current_protocol($url) );
    }

    /**
     * Test matching protocol with SSL
     *
     * Feed URL and return a result that matches "https"
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_urls_with_and_without_https')]
    function test_matching_protocols_with_ssl( $url, $without_ssl, $with_ssl ) {
        yourls_add_filter('is_ssl', 'yourls_return_true');
        $this->assertEquals( $with_ssl, yourls_match_current_protocol($url) );
    }

    /**
     * List of various valid URL with mixed scenarios of IDN
     * Structure: array(URL, expected URL after yourls_sanitize_url (and especially yourls_normalize_uri(), which deals with IDN)
     */
    static function list_of_idn_punycode_utf8_rtl(): \Iterator
    {
        yield [ 'http://ua-test.link'                   , 'http://ua-test.link' ];
        // Ascii.new
        yield [ 'http://ua-test.technology'             , 'http://ua-test.technology' ];
        // Ascii.long
        yield [ 'http://普试.top/'                      , 'http://普试.top/' ];
        // Idn.ascii
        yield [ 'http://ua-test.世界'                   , 'http://ua-test.世界' ];
        // Ascii.idn
        yield [ 'http://普试.世界/'                     , 'http://普试.世界/' ];
        // Idn.idn
        yield [ 'http://ua-test.xn--rhqv96g'            , 'http://ua-test.世界' ];
        // Ascii.punycode
        yield [ 'http://xn--tkvo64f.top'                , 'http://普试.top' ];
        // Punycode.ascii
        yield [ 'http://xn--tkvo64f.xn--rhqv96g'        , 'http://普试.世界'  ];
        // Punycode.punycode
        yield [ 'http://اختبار-القبولالعالمي.top'        , 'http://اختبار-القبولالعالمي.top' ];
        // RTL.ascii
        yield [ 'http://اختبار-القبولالعالمي.شبكة'       , 'http://اختبار-القبولالعالمي.شبكة' ];
        // RTL.RTL
        yield [ 'http://ua-test.link/我的'              , 'http://ua-test.link/我的' ];
        // Ascii.new/Unicode
        yield [ 'http://ua-test.technology/我的'        , 'http://ua-test.technology/我的' ];
        // Ascii.long/Unicode
        yield [ 'http://普试.top/我的'                  , 'http://普试.top/我的' ];
        // Idn.ascii/Unicode
        yield [ 'http://ua-test.世界/我的'              , 'http://ua-test.世界/我的' ];
        // Ascii.idn/Unicode
        yield [ 'http://普试.世界/我的'                 , 'http://普试.世界/我的' ];
        // Idn.idn/Unicode
        yield [ 'http://ختبار-القبولالعالمي.top/我的'    , 'http://ختبار-القبولالعالمي.top/我的' ];
        // RTL.ascii/Unicode
        yield [ 'http://اختبار-القبولالعالمي.شبكة/我的'  , 'http://اختبار-القبولالعالمي.شبكة/我的' ];
    }

    /**
     * Test various cases : domain name / TLD / path with ascii, punycode, utf8 and RTL
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_idn_punycode_utf8_rtl')]
    function test_various_idn_cases($url, $expected) {
        $this->assertEquals( yourls_sanitize_url($url), $expected );
    }

    /**
     * List of URLs to test yourls_get_domain(). Structure: [URL, include_scheme, expected_result]
     */
    static function list_of_get_domain(): \Iterator {
        // Standard well-formed URLs: only host returned
        yield [ 'http://example.com',                     false, 'example.com'      ];
        yield [ 'http://example.com/',                    false, 'example.com'      ];
        yield [ 'http://example.com/path?q=1#frag',       false, 'example.com'      ];
        yield [ 'https://sub.example.com/path',           false, 'sub.example.com'  ];

        // include_scheme=true: scheme:// is prepended
        yield [ 'http://example.com',                     true,  'http://example.com'  ];
        yield [ 'https://example.com/',                   true,  'https://example.com' ];

        // Credentials and port are excluded from the returned domain
        yield [ 'http://user:pass@example.com/',          false, 'example.com'      ];
        yield [ 'http://example.com:8080/path',           false, 'example.com'      ];

        // IPv4 address
        yield [ 'http://192.168.1.1/',                    false, '192.168.1.1'      ];

        // No scheme: parse_url returns it as path, function falls back to using path as host
        yield [ 'example.com',                            false, 'example.com'      ];
        // No scheme + include_scheme=true: scheme is empty so nothing is prepended
        yield [ 'example.com',                            true,  'example.com'      ];

        // Protocol-relative URL: host is parsed but scheme is absent
        yield [ '//example.com/path',                     false, 'example.com'      ];
        yield [ '//example.com/path',                     true,  'example.com'      ];

        // IDN domain: returns ASCII punycode if idn_to_ascii() is available, unicode otherwise
        yield [ 'http://münchen.de/',                     false, function_exists('idn_to_ascii') ? 'xn--mnchen-3ya.de' : 'münchen.de' ];
        yield [ 'http://münchen.de/',                     true,  function_exists('idn_to_ascii') ? 'http://xn--mnchen-3ya.de' : 'http://münchen.de' ];
        yield [ 'http://www.طارق.net/',                  false, function_exists('idn_to_ascii') ? 'www.xn--mgbuq0c.net' : 'www.طارق.net' ];

        // Empty string and no host: return empty
        yield [ '',                                       false, '' ];
        yield [ 'http://',                                false, '' ];

        // Bogus inputs: host position contains chars that fail the hostname regex
        yield [ 'not a valid url',                        false, '' ]; // spaces in host fallback
        yield [ 'javascript:alert(1)',                    false, '' ]; // parentheses from path-as-host
        yield [ 'http://<script>alert(1)</script>/',      false, '' ]; // angle brackets in host
        yield [ 'http://<script>alert(1)</script>/',      true,  '' ]; // same with include_scheme=true

        // data: URI: path used as host, slash and comma fail regex
        yield [ 'data:text/html,<h1>xss</h1>',           false, '' ];

        // Null byte in host (percent-encoded): % is not in [a-zA-Z0-9._-]
        yield [ 'http://evil.com%00.example.com/',        false, '' ];

        // Host that is only invalid characters
        yield [ 'http://!@#$%^&*()/path',                 false, '' ];
    }

    /**
     * Test yourls_get_domain() against well-formed, IDN, bogus and exploit-attempt URLs
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_get_domain')]
    function test_get_domain( $url, $include_scheme, $expected ) {
        $this->assertSame( $expected, yourls_get_domain( $url, $include_scheme ) );
    }

    /**
     * URLs split into protocol / slashes / rest. Structure: [url, protocol, slashes, rest]
     */
    static function list_of_protocol_slashes_rest(): \Iterator {
        yield [ 'mailto:yourls@yourls.org?subject=hey', 'mailto:', '',   'yourls@yourls.org?subject=hey' ];
        yield [ 'http://example.com/blah.html',         'http:',   '//', 'example.com/blah.html' ];
        yield [ 'https://example.com/',                 'https:',  '//', 'example.com/' ];
        yield [ 'scheme:/example.com',                  'scheme:', '',   '/example.com' ];
    }

    /**
     * Test yourls_get_protocol_slashes_and_rest() splits a URL as documented
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_protocol_slashes_rest')]
    function test_get_protocol_slashes_and_rest( $url, $protocol, $slashes, $rest ) {
        $this->assertSame(
            [ 'protocol' => $protocol, 'slashes' => $slashes, 'rest' => $rest ],
            yourls_get_protocol_slashes_and_rest( $url )
        );
    }

    /**
     * Custom key names are honored in the returned array
     */
    function test_get_protocol_slashes_and_rest_custom_keys() {
        $this->assertSame(
            [ 'p' => 'http:', 's' => '//', 'r' => 'example.com/' ],
            yourls_get_protocol_slashes_and_rest( 'http://example.com/', [ 'p', 's', 'r' ] )
        );
    }

    /**
     * Returns false when there is no protocol, or when the key names array isn't exactly 3 items
     */
    function test_get_protocol_slashes_and_rest_returns_false() {
        $this->assertFalse( yourls_get_protocol_slashes_and_rest( 'example.com/no/protocol' ) );
        $this->assertFalse( yourls_get_protocol_slashes_and_rest( 'http://example.com/', [ 'only', 'two' ] ) );
    }

    /**
     * yourls_is_allowed_protocol() with an explicit list of protocols
     */
    function test_is_allowed_protocol_explicit_list() {
        $allowed = [ 'http://', 'https://' ];
        $this->assertTrue(  yourls_is_allowed_protocol( 'http://example.com', $allowed ) );
        $this->assertTrue(  yourls_is_allowed_protocol( 'https://example.com', $allowed ) );
        $this->assertFalse( yourls_is_allowed_protocol( 'javascript:alert(1)', $allowed ) );
        $this->assertFalse( yourls_is_allowed_protocol( 'ftp://example.com', $allowed ) );
    }

    /**
     * yourls_is_allowed_protocol() falls back to the default allowed protocols
     */
    function test_is_allowed_protocol_default_protocols() {
        // http:// and https:// are part of the default allowed protocols
        $this->assertTrue(  yourls_is_allowed_protocol( 'http://example.com' ) );
        $this->assertFalse( yourls_is_allowed_protocol( 'javascript:alert(1)' ) );
    }

    /**
     * yourls_is_allowed_protocol() is filterable
     */
    function test_is_allowed_protocol_is_filterable() {
        yourls_add_filter( 'is_allowed_protocol', 'yourls_return_true' );
        $this->assertTrue( yourls_is_allowed_protocol( 'javascript:alert(1)', [ 'http://' ] ) );
    }

    /**
     * $_SERVER signals and whether yourls_is_ssl() should detect HTTPS.
     * Structure: [ $_SERVER array, expected bool ]
     */
    static function list_of_ssl_signals(): \Iterator {
        yield 'nothing set'              => [ [], false ];
        yield 'HTTPS on'                 => [ [ 'HTTPS' => 'on' ], true ];
        yield 'HTTPS ON (uppercase)'     => [ [ 'HTTPS' => 'ON' ], true ];
        yield 'HTTPS 1'                  => [ [ 'HTTPS' => '1' ], true ];
        yield 'HTTPS off'                => [ [ 'HTTPS' => 'off' ], false ];
        yield 'HTTPS empty'              => [ [ 'HTTPS' => '' ], false ];
        yield 'X-Forwarded-Proto https'  => [ [ 'HTTP_X_FORWARDED_PROTO' => 'https' ], true ];
        yield 'X-Forwarded-Proto HTTPS'  => [ [ 'HTTP_X_FORWARDED_PROTO' => 'HTTPS' ], true ];
        yield 'X-Forwarded-Proto http'   => [ [ 'HTTP_X_FORWARDED_PROTO' => 'http' ], false ];
        yield 'port 443'                 => [ [ 'SERVER_PORT' => '443' ], true ];
        yield 'port 80'                  => [ [ 'SERVER_PORT' => '80' ], false ];
    }

    /**
     * yourls_is_ssl() detects HTTPS from the various $_SERVER signals
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_ssl_signals')]
    function test_is_ssl( $server, $expected ) {
        $_SERVER = $server;
        $this->assertSame( $expected, yourls_is_ssl() );
    }

    /**
     * yourls_is_ssl() is filterable
     */
    function test_is_ssl_is_filterable() {
        $_SERVER = [];
        yourls_add_filter( 'is_ssl', 'yourls_return_true' );
        $this->assertTrue( yourls_is_ssl() );
    }

    /**
     * yourls_is_rawurlencoded() detects encoded strings
     */
    function test_is_rawurlencoded() {
        $this->assertTrue(  yourls_is_rawurlencoded( 'hello%20world' ) );
        $this->assertTrue(  yourls_is_rawurlencoded( '%21' ) );
        $this->assertFalse( yourls_is_rawurlencoded( 'hello world' ) );
        $this->assertFalse( yourls_is_rawurlencoded( 'plain' ) );
    }

    /**
     * yourls_rawurldecode_while_encoded() decodes until nothing is left encoded
     */
    function test_rawurldecode_while_encoded() {
        // multiple encoding: %2521 -> %21 -> !
        $this->assertSame( '!', yourls_rawurldecode_while_encoded( '%2521' ) );
        $this->assertSame( 'hello world', yourls_rawurldecode_while_encoded( 'hello%20world' ) );
        $this->assertSame( 'plain', yourls_rawurldecode_while_encoded( 'plain' ) );
    }

}
