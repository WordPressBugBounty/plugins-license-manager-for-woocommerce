<?php

namespace LicenseManagerForWooCommerce\Settings;

defined('ABSPATH') || exit;

class Notifications
{
    /**
     * Notifications constructor.
     */
    public function __construct()
    {
        $this->initSectionNotifications();
    }

    /**
     * Notification events shown as a Pro teaser. Nothing is saved.
     *
     * @return array
     */
    public static function getEvents()
    {
        return array(
            array(
                'id'     => 'create',
                'method' => 'CREATE',
                'name'   => 'create license notification',
                'class'  => 'text-primary',
            ),
            array(
                'id'     => 'activate',
                'method' => 'ACTIVATE',
                'name'   => 'activate license notification',
                'class'  => 'text-success',
            ),
            array(
                'id'     => 'deactivate',
                'method' => 'DEACTIVATE',
                'name'   => 'deactivate license notification',
                'class'  => 'text-warning',
            ),
            array(
                'id'     => 'delete',
                'method' => 'DELETE',
                'name'   => 'delete license notification',
                'class'  => 'text-danger',
            ),
            array(
                'id'     => 'validate',
                'method' => 'VALIDATE',
                'name'   => 'validate license notification',
                'class'  => 'text-success',
            ),
        );
    }

    /**
     * Initializes the notifications settings section.
     *
     * @return void
     */
    private function initSectionNotifications()
    {
        add_settings_section(
            'lmfwc_notifications_section',
            __('Enable/disable license notifications', 'license-manager-for-woocommerce'),
            null,
            'lmfwc_notifications'
        );

        add_settings_field(
            'lmfwc_enabled_notifications',
            __('License notifications', 'license-manager-for-woocommerce'),
            array($this, 'fieldEnabledNotifications'),
            'lmfwc_notifications',
            'lmfwc_notifications_section'
        );
    }

    /**
     * Disabled Pro checkboxes. They do not post or store a setting.
     *
     * @return void
     */
    public function fieldEnabledNotifications()
    {
        $aria = esc_attr__('Upgrade to Pro', 'license-manager-for-woocommerce');
        $html = '<div class="lmfwc-pro-setting" role="button" tabindex="0" aria-label="' . $aria . '">';
        $html .= '<fieldset disabled>';

        foreach (self::getEvents() as $event) {
            $html .= '<label>';
            $html .= '<input type="checkbox" disabled>';
            $html .= sprintf(
                ' <code><b class="%s">%s</b> - %s</code>',
                esc_attr($event['class']),
                esc_html($event['method']),
                esc_html($event['name'])
            );
            $html .= '</label><br>';
        }

        $html .= '</fieldset>';
        $html .= ' <span class="lmfwc-pro-badge-small">PRO</span>';
        $html .= sprintf(
            '<p class="description" style="margin-top: 1em;">%s</p>',
            esc_html__('Push notifications for license events are available in Pro.', 'license-manager-for-woocommerce')
        );
        $html .= '</div>';

        echo $html;
    }
}
