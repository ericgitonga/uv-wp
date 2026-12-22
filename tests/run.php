<?php
/**
 * Unit test suite for Umoja Voices (uv-wp) core functions.
 *
 * Usage:
 *   php tests/run.php
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( string $text ): string {
        return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
    }
}
if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( string $url ): string {
        return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
    }
}

require_once dirname( __DIR__ ) . '/wp-content/plugins/uv-wp-content/includes/constants-and-helpers.php';
require_once dirname( __DIR__ ) . '/wp-content/plugins/uv-wp-content/includes/storage-and-activity.php';

$passed = 0;
$failed = 0;

function uv_assert( bool $cond, string $message ): void {
    global $passed, $failed;
    if ( $cond ) {
        $passed++;
        echo "PASS: {$message}\n";
    } else {
        $failed++;
        fwrite( STDERR, "FAIL: {$message}\n" );
    }
}

// 1. Lyrics paste parser & round-trip serializer
$paste = "Verse 1\n[S] Morning breaks over the hills\nOne voice calls\n\nChorus\n[ALL] Rising together\nFour parts, one song\n\nBridge\nCarry forward";
$parsed = uv_parse_lyrics_paste( $paste );
uv_assert( count( $parsed ) === 3, 'uv_parse_lyrics_paste extracts 3 sections' );
uv_assert( $parsed[0]['sectionType'] === 'verse' && $parsed[0]['voiceTags'] === array( 'S' ), 'Verse 1 parsed with S tag' );
uv_assert( $parsed[1]['sectionType'] === 'chorus' && $parsed[1]['voiceTags'] === array( 'SATB' ), 'Chorus parsed with [ALL] normalized to SATB' );
uv_assert( $parsed[2]['sectionType'] === 'bridge' && $parsed[2]['voiceTags'] === array( 'SATB' ), 'Bridge carries forward SATB tag' );

$serialized = uv_serialize_lyrics_for_edit( $parsed );
$reparsed   = uv_parse_lyrics_paste( $serialized );
uv_assert( $reparsed === $parsed, 'uv_serialize_lyrics_for_edit round-trips losslessly' );

// 2. EAT Timestamp Formatter
$eat = uv_format_eat( '2026-07-21 09:04:00' );
uv_assert( strpos( $eat, '12:04 EAT' ) !== false && strpos( $eat, '21 Jul 2026' ) !== false, 'uv_format_eat converts UTC to Africa/Nairobi (+3)' );

// 3. User-Agent Parser
$ua1 = uv_parse_user_agent( 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/128.0.0.0 Safari/537.36' );
uv_assert( $ua1['browser'] === 'Chrome' && $ua1['os'] === 'Linux', 'uv_parse_user_agent detects Chrome on Linux' );

$ua2 = uv_parse_user_agent( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Version/17.0 Safari/605.1.15' );
uv_assert( $ua2['browser'] === 'Safari' && $ua2['os'] === 'macOS', 'uv_parse_user_agent detects Safari on macOS' );

// 4. Media Kind Detector & Embed URL
uv_assert( uv_detect_media_kind( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) === 'youtube', 'uv_detect_media_kind detects YouTube' );
uv_assert( uv_detect_media_kind( 'https://drive.google.com/file/d/12345/view' ) === 'drive', 'uv_detect_media_kind detects Google Drive' );
uv_assert( uv_detect_media_kind( 'https://example.com/track.mp3' ) === 'audio', 'uv_detect_media_kind detects MP3 audio' );
uv_assert( uv_detect_media_kind( 'https://example.com/clip.mp4' ) === 'video', 'uv_detect_media_kind detects MP4 video' );
uv_assert( strpos( (string) uv_get_embed_url( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube' ), 'youtube.com/embed/dQw4w9WgXcQ' ) !== false, 'uv_get_embed_url builds YouTube embed URL' );

// 5. Linkify Text
$linked = uv_linkify_text( 'Support [WRAK](https://whiteribbonalliancekenya.org/) and visit https://umojavoices.co.ke' );
uv_assert( strpos( $linked, 'href="https://whiteribbonalliancekenya.org/"' ) !== false && strpos( $linked, '>WRAK</a>' ) !== false, 'uv_linkify_text converts [text](url)' );
uv_assert( strpos( $linked, 'href="https://umojavoices.co.ke"' ) !== false, 'uv_linkify_text auto-links bare URLs' );

// 6. Audio Magic-Byte Sniffing
$tmp_mp3 = tempnam( sys_get_temp_dir(), 'uv_test_mp3_' );
file_put_contents( $tmp_mp3, "ID3\x04\x00\x00\x00\x00\x00\x00\x00\x00" );
uv_assert( uv_verify_audio_magic_bytes( $tmp_mp3 ) === true, 'uv_verify_audio_magic_bytes accepts ID3 MP3 header' );
file_put_contents( $tmp_mp3, "NOT_AUDIO_BYTES" );
uv_assert( uv_verify_audio_magic_bytes( $tmp_mp3 ) === false, 'uv_verify_audio_magic_bytes rejects non-audio bytes' );
@unlink( $tmp_mp3 );

// 7. Africa x AI P0 Security Regression Guards (#8, #10)
$deploy_yml = (string) file_get_contents( dirname( __DIR__ ) . '/.github/workflows/deploy-ftp.yml' );
uv_assert( strpos( $deploy_yml, 'ssl:verify-certificate no' ) === false, 'deploy-ftp.yml forbids ssl:verify-certificate no' );
uv_assert( strpos( $deploy_yml, '--delete' ) === false, 'deploy-ftp.yml forbids destructive --delete mirror flag' );
uv_assert( strpos( $deploy_yml, 'ssl.create_default_context()' ) !== false, 'deploy-ftp.yml enforces ssl.create_default_context()' );
uv_assert( strpos( $deploy_yml, 'letsencrypt_geny_intermediates.pem' ) !== false, 'deploy-ftp.yml bundles Gen-Y CA intermediates' );
uv_assert( is_file( dirname( __DIR__ ) . '/.github/certs/letsencrypt_geny_intermediates.pem' ), 'Gen-Y CA bundle exists in repo' );

$auth_src = (string) file_get_contents( dirname( __DIR__ ) . '/wp-content/plugins/uv-wp-content/includes/auth-and-actions.php' );
uv_assert( strpos( $auth_src, 'default-secret-key' ) === false, 'auth-and-actions.php contains no hardcoded default secret fallback' );

// 8. Multi-bucket magic-byte upload validation & Privacy Policy route (#14, #15)
$tmp_pdf = tempnam( sys_get_temp_dir(), 'uv_pdf_' );
file_put_contents( $tmp_pdf, "%PDF-1.7\n" );
uv_assert( uv_verify_upload_magic_bytes( $tmp_pdf, 'sheet-music' ) === true, 'uv_verify_upload_magic_bytes accepts valid PDF' );
file_put_contents( $tmp_pdf, "<html>not pdf</html>" );
uv_assert( uv_verify_upload_magic_bytes( $tmp_pdf, 'sheet-music' ) === false, 'uv_verify_upload_magic_bytes rejects spoofed PDF' );
@unlink( $tmp_pdf );

$tmp_img = tempnam( sys_get_temp_dir(), 'uv_img_' );
file_put_contents( $tmp_img, "\x89PNG\r\n\x1A\n\x00\x00\x00\x0D" );
uv_assert( uv_verify_upload_magic_bytes( $tmp_img, 'profile-photos' ) === true, 'uv_verify_upload_magic_bytes accepts valid PNG' );
file_put_contents( $tmp_img, "GIF89aFAKE" );
uv_assert( uv_verify_upload_magic_bytes( $tmp_img, 'profile-photos' ) === false, 'uv_verify_upload_magic_bytes rejects unsupported image bytes' );
@unlink( $tmp_img );

$tmp_vid = tempnam( sys_get_temp_dir(), 'uv_vid_' );
file_put_contents( $tmp_vid, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00" );
uv_assert( uv_verify_upload_magic_bytes( $tmp_vid, 'video' ) === true, 'uv_verify_upload_magic_bytes accepts valid MP4' );
file_put_contents( $tmp_vid, "FAKEVIDEO123456" );
uv_assert( uv_verify_upload_magic_bytes( $tmp_vid, 'video' ) === false, 'uv_verify_upload_magic_bytes rejects spoofed video' );
@unlink( $tmp_vid );

$fn_src = (string) file_get_contents( dirname( __DIR__ ) . '/wp-content/themes/uv-wp/functions.php' );
uv_assert( strpos( $fn_src, "=== '/privacy'" ) !== false, 'functions.php registers public /privacy route' );
uv_assert( strpos( $fn_src, 'Privacy Policy' ) !== false, 'functions.php links Privacy Policy in footer' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
