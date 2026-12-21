<?php

/**
 * Formatting functions for URLs
 */
#[\PHPUnit\Framework\Attributes\Group('formatting')]
#[\PHPUnit\Framework\Attributes\Group('referrer')]
class ReferrerTest extends PHPUnit\Framework\TestCase {

    protected $backup;

    protected function setUp(): void {
        $this->backup = $_SERVER;
    }

    protected function tearDown(): void {
        $_SERVER = $this->backup;
    }

    function test_no_referrer() {
        unset($_SERVER['HTTP_REFERER']);
        $this->assertEquals('direct', yourls_get_referrer());
    }

    function test_referrer() {
        $ref = 'http://'.rand_str();
        $_SERVER['HTTP_REFERER'] = $ref;
        $this->assertEquals(yourls_get_referrer(), $ref);
    }

    function test_long_referrer() {
        $ref = 'http://'.str_repeat(rand_str(), 10);
        $_SERVER['HTTP_REFERER'] = $ref;
        $this->assertNotEquals(yourls_get_referrer(), $ref);
    }

    /**
     * Referrers with a scheme hidden behind character references
     */
    public static function list_of_entity_encoded_referrers(): \Iterator {
        yield 'numeric entity'        => ['&#106;avascript:alert(document.domain)'];
        yield 'padded numeric entity' => ['&#0000106;avascript:alert(1)'];
        yield 'hex entity'            => ['&#x6A;avascript:alert(1)'];
        yield 'data scheme'           => ['&#100;ata:text/html,alert(1)'];
        yield 'CR entity in scheme'   => ['java&#13;script:alert(document.domain)//'];
        yield 'CR hex entity'         => ['java&#x0D;script:alert(document.domain)//'];
    }

    /**
     * A referrer with an entity-encoded scheme is not stored, and not linked
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_entity_encoded_referrers')]
    function test_entity_encoded_referrer_is_rejected(string $ref) {
        $_SERVER['HTTP_REFERER'] = $ref;
        $this->assertSame('', yourls_get_referrer());

        ob_start();
        yourls_html_link($ref);
        $this->assertStringContainsString('href=""', ob_get_clean());
    }

    /**
     * Referrers that only become a scheme after display escaping
     */
    public static function list_of_referrers_with_scheme_created_by_display_escaping(): \Iterator {
        yield 'NUL entity in scheme'   => ['javas&#0;cript:alert(document.domain)'];
        yield 'escaped numeric entity' => ['javascript&amp;#58;alert(document.domain)'];
    }

    /**
     * A stored referrer cannot be linked with a disallowed scheme
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('list_of_referrers_with_scheme_created_by_display_escaping')]
    function test_referrer_with_scheme_created_by_display_escaping_is_not_linked(string $ref) {
        $_SERVER['HTTP_REFERER'] = $ref;

        ob_start();
        yourls_html_link(yourls_get_referrer());
        preg_match('/href="([^"]*)"/', ob_get_clean(), $matches);
        $this->assertSame('', yourls_get_protocol(yourls_decode_url_for_protocol_check($matches[1])));
    }

}
