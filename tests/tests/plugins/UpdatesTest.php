<?php

/**
 * Plugin update check helpers
 */
#[\PHPUnit\Framework\Attributes\Group('plugins')]
class UpdatesTest extends PHPUnit\Framework\TestCase {

    /**
     * Normalize dotted versions and ignore issue numbers
     */
    public function test_normalize_version() {
        $this->assertSame( '1.2.3', yourls_plugin_update_normalize_version( 'v1.2.3' ) );
        $this->assertSame( '3.1.0', yourls_plugin_update_normalize_version( 'Plugin Name 3.1.0' ) );
        $this->assertSame( '1.2', yourls_plugin_update_normalize_version( '1.2' ) );
        $this->assertSame( '', yourls_plugin_update_normalize_version( 'Merge pull request #139' ) );
    }

    /**
     * Compare installed and latest versions
     */
    public function test_update_status() {
        $this->assertSame( 'update_available', yourls_plugin_update_status( '1.1', '1.2' ) );
        $this->assertSame( 'up_to_date', yourls_plugin_update_status( '1.2', '1.2' ) );
        $this->assertSame( 'up_to_date', yourls_plugin_update_status( '1.3', '1.2' ) );
        $this->assertSame( 'unknown', yourls_plugin_update_status( '1.1', '' ) );
    }

    /**
     * Parse GitHub plugin URIs, including .git and tree paths
     */
    public function test_parse_github_url() {
        $plain = yourls_plugin_update_parse_github_url( 'https://github.com/YOURLS/mass-remove-links/' );
        $this->assertSame( 'YOURLS', $plain['owner'] );
        $this->assertSame( 'mass-remove-links', $plain['repo'] );

        $git = yourls_plugin_update_parse_github_url( 'https://github.com/armujahid/Admin-reCaptcha.git' );
        $this->assertSame( 'Admin-reCaptcha', $git['repo'] );

        $tree = yourls_plugin_update_parse_github_url( 'https://github.com/example/repo/tree/main/plugins/demo' );
        $this->assertSame( 'plugins/demo', $tree['path'] );

        $this->assertNull( yourls_plugin_update_parse_github_url( 'https://example.com/plugin' ) );
        $this->assertNull( yourls_plugin_update_parse_github_url( 'http://yourls.org/' ) );
    }

    /**
     * Read versions from a GitHub Atom feed
     */
    public function test_versions_from_atom() {
        $atom = '<feed><entry><title>1.2</title><link href="https://github.com/YOURLS/mass-remove-links/releases/tag/1.2"/></entry>'
            . '<entry><title>1.1</title><link href="https://github.com/YOURLS/mass-remove-links/releases/tag/1.1"/></entry></feed>';
        $versions = yourls_plugin_update_versions_from_atom( $atom );
        $this->assertSame( '1.2', yourls_plugin_update_highest_version( $versions ) );
    }

    /**
     * Read versions from JSON and plugin headers
     */
    public function test_versions_from_json_and_header() {
        $this->assertSame( '2.0.1', yourls_plugin_update_version_from_json( '{"version":"2.0.1"}' ) );
        $header = "<?php\n/*\nPlugin Name: Demo\nVersion: 1.4.0\n*/\n";
        $this->assertSame( '1.4.0', yourls_plugin_update_version_from_plugin_header( $header ) );
        $this->assertSame( 'Demo', yourls_plugin_update_name_from_plugin_header( $header ) );
        $this->assertTrue( yourls_plugin_update_names_match( 'Mass Remove Links', 'mass remove links' ) );
        $this->assertFalse( yourls_plugin_update_names_match( 'Change Password', 'Sleeky' ) );
    }

    /**
     * Reject local update URLs
     */
    public function test_local_update_url_is_unsafe() {
        $this->assertFalse( yourls_plugin_update_url_is_safe( 'http://127.0.0.1/plugin.json' ) );
        $this->assertFalse( yourls_plugin_update_url_is_safe( 'file:///etc/passwd' ) );
        $this->assertTrue( yourls_plugin_update_url_has_safe_shape( 'https://codeload.github.com/YOURLS/timezones/zip/HEAD' ) );
        $this->assertFalse( yourls_plugin_update_url_has_safe_shape( 'http://127.0.0.1/plugin.json' ) );
        $this->assertFalse( yourls_plugin_update_url_has_safe_shape( 'http://localhost/plugin.zip' ) );
        $this->assertFalse( yourls_plugin_update_url_has_safe_shape( 'file:///etc/passwd' ) );
    }

    /**
     * Detect settings files that must survive a plugin folder replace
     */
    public function test_settings_file_detection() {
        $this->assertTrue( yourls_plugin_update_is_settings_file( 'config.php', array() ) );
        $this->assertTrue( yourls_plugin_update_is_settings_file( 'includes/settings.php', array() ) );
        $this->assertTrue( yourls_plugin_update_is_settings_file( 'custom.local.php', array() ) );
        $this->assertTrue( yourls_plugin_update_is_settings_file( 'keys.json', array( 'keys.json' ) ) );
        $this->assertFalse( yourls_plugin_update_is_settings_file( 'plugin.php', array() ) );
    }

    /**
     * Restore plugin-folder settings after new files are copied
     */
    public function test_restore_settings_files_keeps_config() {
        $root   = sys_get_temp_dir() . '/yourls-preserve-' . bin2hex( random_bytes( 3 ) );
        $backup = $root . '/backup';
        $live   = $root . '/live';
        mkdir( $backup, 0755, true );
        mkdir( $live, 0755, true );
        file_put_contents( $backup . '/plugin.php', "<?php\n/* Plugin Name: Demo */\n" );
        file_put_contents( $backup . '/config.php', "<?php\nreturn 'keep-me';\n" );
        file_put_contents( $live . '/plugin.php', "<?php\n/* Plugin Name: Demo new */\n" );
        file_put_contents( $live . '/config.php', "<?php\nreturn 'package-default';\n" );

        $restored = yourls_plugin_update_restore_settings_files( $backup, $live, array() );
        $this->assertGreaterThan( 0, $restored );
        $this->assertSame( "<?php\nreturn 'keep-me';\n", file_get_contents( $live . '/config.php' ) );
        $this->assertSame( "<?php\n/* Plugin Name: Demo new */\n", file_get_contents( $live . '/plugin.php' ) );

        yourls_plugin_update_rmdir( $root );
    }
}
