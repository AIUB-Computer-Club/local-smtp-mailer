<?php
/**
 * Plugin Name: Localhost SMTP Mailer (mailer-fix)
 * Plugin URI:  https://github.com/AIUB-Computer-Club/local-smtp-mailer
 * Description: Zero-config fix for WordPress sites on cPanel and Linux hosts where native PHP mail() is disabled. Relays email seamlessly through local MTA (127.0.0.1:25) with zero dependencies.
 * Version:     1.0.0
 * Author:      AIUB Computer Club (ACC) Dev Team
 * Author URI:  https://aiubcc.org
 * License:     MIT
 * Text Domain: local-smtp-mailer
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('phpmailer_init', function ($phpmailer) {
    // Force PHPMailer to route via localhost SMTP instead of native PHP mail()
    $phpmailer->isSMTP();
    
    // Configurable via wp-config.php constants, or sensible defaults
    $phpmailer->Host        = defined('LOCAL_SMTP_HOST') ? LOCAL_SMTP_HOST : '127.0.0.1';
    $phpmailer->Port        = defined('LOCAL_SMTP_PORT') ? (int) LOCAL_SMTP_PORT : 25;
    $phpmailer->SMTPAuth    = defined('LOCAL_SMTP_AUTH') ? (bool) LOCAL_SMTP_AUTH : false;
    $phpmailer->SMTPSecure  = defined('LOCAL_SMTP_SECURE') ? LOCAL_SMTP_SECURE : false;
    $phpmailer->SMTPAutoTLS = false;
    $phpmailer->Timeout     = 10;

    // Optional credentials if local SMTP requires auth
    if ($phpmailer->SMTPAuth) {
        $phpmailer->Username = defined('LOCAL_SMTP_USER') ? LOCAL_SMTP_USER : '';
        $phpmailer->Password = defined('LOCAL_SMTP_PASS') ? LOCAL_SMTP_PASS : '';
    }

    // Clean default sender if WordPress defaults to "wordpress@yourdomain.com"
    if (defined('LOCAL_SMTP_FROM') && !empty(LOCAL_SMTP_FROM)) {
        $phpmailer->From = LOCAL_SMTP_FROM;
    } elseif (empty($phpmailer->From) || strpos($phpmailer->From, 'wordpress@') === 0) {
        $serverName = isset($_SERVER['SERVER_NAME']) ? sanitize_text_field($_SERVER['SERVER_NAME']) : '';
        $serverName = preg_replace('/^www\./i', '', $serverName);
        if ($serverName) {
            $phpmailer->From = 'noreply@' . $serverName;
        }
    }

    if (defined('LOCAL_SMTP_FROM_NAME') && !empty(LOCAL_SMTP_FROM_NAME)) {
        $phpmailer->FromName = LOCAL_SMTP_FROM_NAME;
    } elseif (empty($phpmailer->FromName) || $phpmailer->FromName === 'WordPress') {
        $phpmailer->FromName = get_bloginfo('name');
    }
}, 999);
