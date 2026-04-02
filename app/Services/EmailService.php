<?php

namespace App\Services;

/**
 * Email service for authentication operations
 */
class EmailService
{
    /**
     * Send password reset email
     */
    public function sendResetPasswordEmail($email, $resetToken)
    {
        // Check if password reset emails are enabled
        if (!\get_option('okhub_jwt_enable_password_reset_email', true)) {
            return false;
        }

        // When using OTP, we still provide resetUrl for backward compatibility (token can be OTP or token)
        $resetUrl = \add_query_arg([
            'token' => $resetToken
        ], \home_url('/login'));

        $subject = sprintf('[%s] Đặt lại mật khẩu', \get_bloginfo('name'));

        // Apply filter to allow subject customization
        $subject = \apply_filters('okhub_jwt_reset_password_email_subject', $subject, [
            'email' => $email,
            'reset_url' => $resetToken,
            'site_name' => \get_bloginfo('name')
        ]);

        $message = $this->getResetPasswordEmailTemplate($resetToken);

        $headers = ['Content-Type: text/html; charset=UTF-8'];

        // Apply filter to allow headers customization
        $headers = \apply_filters('okhub_jwt_reset_password_email_headers', $headers, [
            'email' => $email,
            'reset_url' => $resetToken
        ]);

        // Fire action hook before sending email
        \do_action('okhub_jwt_before_reset_password_email', $email, $resetToken, $subject, $message, $headers);

        $result = \wp_mail($email, $subject, $message, $headers);

        // Fire action hook after sending email
        \do_action('okhub_jwt_reset_password_email_sent', $email, $resetToken, $result);

        return $result;
    }

    /**
     * Send password changed notification email
     */
    public function sendPasswordChangedEmail($email)
    {
        // Check if password changed emails are enabled
        if (!\get_option('okhub_jwt_enable_password_changed_email', true)) {
            return false;
        }

        $subject = sprintf('[%s] Mật khẩu đã được thay đổi', \get_bloginfo('name'));

        // Apply filter to allow subject customization
        $subject = \apply_filters('okhub_jwt_password_changed_email_subject', $subject, [
            'email' => $email,
            'site_name' => \get_bloginfo('name')
        ]);

        $message = $this->getPasswordChangedEmailTemplate();

        $headers = ['Content-Type: text/html; charset=UTF-8'];

        // Apply filter to allow headers customization
        $headers = \apply_filters('okhub_jwt_password_changed_email_headers', $headers, [
            'email' => $email
        ]);

        // Fire action hook before sending email
        \do_action('okhub_jwt_before_password_changed_email', $email, $subject, $message, $headers);

        $result = \wp_mail($email, $subject, $message, $headers);

        // Fire action hook after sending email
        \do_action('okhub_jwt_password_changed_email_sent', $email, $result);

        return $result;
    }

    /**
     * Send welcome email for new users
     */
    public function sendWelcomeEmail($email, $username)
    {
        // Check if welcome emails are enabled
        if (!\get_option('okhub_jwt_enable_welcome_email', true)) {
            return false;
        }

        $subject = sprintf('[%s] Chào mừng bạn đến với %s', \get_bloginfo('name'), \get_bloginfo('name'));

        // Apply filter to allow subject customization
        $subject = \apply_filters('okhub_jwt_welcome_email_subject', $subject, [
            'email' => $email,
            'username' => $username,
            'site_name' => \get_bloginfo('name')
        ]);

        $message = $this->getWelcomeEmailTemplate($username);

        $headers = ['Content-Type: text/html; charset=UTF-8'];

        // Apply filter to allow headers customization
        $headers = \apply_filters('okhub_jwt_welcome_email_headers', $headers, [
            'email' => $email,
            'username' => $username
        ]);

        // Fire action hook before sending email
        \do_action('okhub_jwt_before_welcome_email', $email, $username, $subject, $message, $headers);

        $result = \wp_mail($email, $subject, $message, $headers);

        // Fire action hook after sending email
        \do_action('okhub_jwt_welcome_email_sent', $email, $username, $result);

        return $result;
    }

    /**
     * Get password reset email template
     */
    private function getResetPasswordEmailTemplate($resetToken)
    {
        $siteName = \get_bloginfo('name');
        $siteUrl = \get_bloginfo('url');

        $template = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Đặt lại mật khẩu</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='background-color: #f8f9fa; padding: 30px; border-radius: 10px;'>
                <h2 style='color: #007cba; margin-bottom: 20px;'>Đặt lại mật khẩu</h2>
                
                <p>Xin chào,</p>
                
                <p>Bạn đã yêu cầu đặt lại mật khẩu cho tài khoản tại <strong>{$siteName}</strong>.</p>
                
                <p>Để đặt lại mật khẩu, vui lòng sử dụng mã OTP bên dưới:</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <div style='background-color: #007cba; color: white; padding: 20px; border-radius: 10px; display: inline-block; font-size: 24px; font-weight: bold; letter-spacing: 3px; border: 2px solid #005a87;'>{$resetToken}</div>
                </div>
                
                <p>Vui lòng nhập mã OTP này vào form đặt lại mật khẩu trên website.</p>
                
                <p><strong>Lưu ý:</strong> Mã OTP này sẽ hết hạn sau 1 giờ. Nếu bạn không yêu cầu đặt lại mật khẩu, vui lòng bỏ qua email này.</p>
                
                <p>Trân trọng,<br><strong>{$siteName}</strong></p>
                
                <hr style='margin: 30px 0; border: none; border-top: 1px solid #dee2e6;'>
                <p style='font-size: 12px; color: #6c757d;'>Email này được gửi từ {$siteUrl}</p>
            </div>
        </body>
        </html>";

        // Apply filter to allow template customization
        return \apply_filters('okhub_jwt_reset_password_email_template', $template, [
            'reset_url' => $resetToken,
            'site_name' => $siteName,
            'site_url' => $siteUrl
        ]);
    }

    /**
     * Get password changed email template
     */
    private function getPasswordChangedEmailTemplate()
    {
        $siteName = \get_bloginfo('name');
        $siteUrl = \get_bloginfo('url');
        $loginUrl = \wp_login_url();

        $template = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Mật khẩu đã được thay đổi</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='background-color: #f8f9fa; padding: 30px; border-radius: 10px;'>
                <h2 style='color: #28a745; margin-bottom: 20px;'>Mật khẩu đã được thay đổi</h2>
                
                <p>Xin chào,</p>
                
                <p>Mật khẩu cho tài khoản của bạn tại <strong>{$siteName}</strong> đã được thay đổi thành công.</p>
                
                <p>Nếu bạn đã thực hiện thay đổi này, bạn có thể bỏ qua email này.</p>
                
                <p>Nếu bạn không thực hiện thay đổi này, vui lòng liên hệ ngay với chúng tôi để được hỗ trợ.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$loginUrl}' style='background-color: #007cba; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;'>Đăng nhập</a>
                </div>
                
                <p>Trân trọng,<br><strong>{$siteName}</strong></p>
                
                <hr style='margin: 30px 0; border: none; border-top: 1px solid #dee2e6;'>
                <p style='font-size: 12px; color: #6c757d;'>Email này được gửi từ {$siteUrl}</p>
            </div>
        </body>
        </html>";

        // Apply filter to allow template customization
        return \apply_filters('okhub_jwt_password_changed_email_template', $template, [
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'login_url' => $loginUrl
        ]);
    }

    /**
     * Get welcome email template
     */
    private function getWelcomeEmailTemplate($username)
    {
        $siteName = \get_bloginfo('name');
        $siteUrl = \get_bloginfo('url');
        $loginUrl = \wp_login_url();

        $template = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Chào mừng bạn đến với {$siteName}</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='background-color: #f8f9fa; padding: 30px; border-radius: 10px;'>
                <h2 style='color: #007cba; margin-bottom: 20px;'>Chào mừng bạn đến với {$siteName}!</h2>
                
                <p>Xin chào <strong>{$username}</strong>,</p>
                
                <p>Cảm ơn bạn đã đăng ký tài khoản tại <strong>{$siteName}</strong>. Tài khoản của bạn đã được tạo thành công!</p>
                
                <p>Bây giờ bạn có thể đăng nhập và sử dụng tất cả các tính năng của website.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$loginUrl}' style='background-color: #007cba; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;'>Đăng nhập ngay</a>
                </div>
                
                <p>Nếu bạn có bất kỳ câu hỏi nào, đừng ngần ngại liên hệ với chúng tôi.</p>
                
                <p>Trân trọng,<br><strong>{$siteName}</strong></p>
                
                <hr style='margin: 30px 0; border: none; border-top: 1px solid #dee2e6;'>
                <p style='font-size: 12px; color: #6c757d;'>Email này được gửi từ {$siteUrl}</p>
            </div>
        </body>
        </html>";

        // Apply filter to allow template customization
        return \apply_filters('okhub_jwt_welcome_email_template', $template, [
            'username' => $username,
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'login_url' => $loginUrl
        ]);
    }

    /**
     * Check if a specific email type is enabled
     */
    public function isEmailEnabled($emailType)
    {
        switch ($emailType) {
            case 'welcome':
                return \get_option('okhub_jwt_enable_welcome_email', true);
            case 'password_changed':
                return \get_option('okhub_jwt_enable_password_changed_email', true);
            case 'password_reset':
                return \get_option('okhub_jwt_enable_password_reset_email', true);
            default:
                return false;
        }
    }

    /**
     * Get all email settings status
     */
    public function getEmailSettings()
    {
        return [
            'welcome' => \get_option('okhub_jwt_enable_welcome_email', true),
            'password_changed' => \get_option('okhub_jwt_enable_password_changed_email', true),
            'password_reset' => \get_option('okhub_jwt_enable_password_reset_email', true)
        ];
    }
}
