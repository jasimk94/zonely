<?php

namespace App\Services\Support;

use App\Models\Setting;
use Throwable;

/** Admin-controlled WhatsApp button and Live Chat widget (Admin → Trust & support → WhatsApp & Live Chat). */
class SupportWidgets
{
    public const KEY = 'support_widgets';

    public static function get(): array
    {
        try {
            $s = (array) Setting::get(self::KEY, []);
        } catch (Throwable) {
            $s = [];
        }

        return [
            'whatsapp_enabled' => (bool) ($s['whatsapp_enabled'] ?? false),
            'whatsapp_number' => (string) ($s['whatsapp_number'] ?? ''),
            'whatsapp_message' => (string) ($s['whatsapp_message'] ?? 'Hello, I need help with my account.'),
            'whatsapp_label' => (string) ($s['whatsapp_label'] ?? 'Chat on WhatsApp'),
            'chat_enabled' => (bool) ($s['chat_enabled'] ?? false),
            'chat_title' => (string) ($s['chat_title'] ?? 'Live support'),
            'chat_greeting' => (string) ($s['chat_greeting'] ?? 'Hi! How can we help you today?'),
            'chat_offline_message' => (string) ($s['chat_offline_message'] ?? 'Leave a message and we will reply here as soon as we can.'),
            'chat_guests' => (bool) ($s['chat_guests'] ?? true),
            'chat_hours' => (string) ($s['chat_hours'] ?? ''),
            'show_public' => (bool) ($s['show_public'] ?? true),
            'show_dashboard' => (bool) ($s['show_dashboard'] ?? true),
            'position' => in_array($s['position'] ?? 'right', ['left', 'right'], true) ? ($s['position'] ?? 'right') : 'right',
        ];
    }

    public static function save(array $data): void
    {
        Setting::put(self::KEY, [
            'whatsapp_enabled' => (bool) ($data['whatsapp_enabled'] ?? false),
            'whatsapp_number' => preg_replace('/\D+/', '', (string) ($data['whatsapp_number'] ?? '')),
            'whatsapp_message' => trim((string) ($data['whatsapp_message'] ?? '')),
            'whatsapp_label' => trim((string) ($data['whatsapp_label'] ?? '')) ?: 'Chat on WhatsApp',
            'chat_enabled' => (bool) ($data['chat_enabled'] ?? false),
            'chat_title' => trim((string) ($data['chat_title'] ?? '')) ?: 'Live support',
            'chat_greeting' => trim((string) ($data['chat_greeting'] ?? '')),
            'chat_offline_message' => trim((string) ($data['chat_offline_message'] ?? '')),
            'chat_guests' => (bool) ($data['chat_guests'] ?? false),
            'chat_hours' => trim((string) ($data['chat_hours'] ?? '')),
            'show_public' => (bool) ($data['show_public'] ?? false),
            'show_dashboard' => (bool) ($data['show_dashboard'] ?? false),
            'position' => $data['position'] ?? 'right',
        ]);
    }

    /** wa.me click-to-chat link (number in international format, digits only). */
    public static function whatsappUrl(?array $s = null): ?string
    {
        $s ??= self::get();
        if (! $s['whatsapp_enabled'] || strlen($s['whatsapp_number']) < 8) {
            return null;
        }

        return 'https://wa.me/'.$s['whatsapp_number'].($s['whatsapp_message'] !== '' ? '?text='.rawurlencode($s['whatsapp_message']) : '');
    }

    public static function visibleOn(string $area): bool
    {
        $s = self::get();
        $any = self::whatsappUrl($s) !== null || $s['chat_enabled'];

        return $any && ($area === 'public' ? $s['show_public'] : $s['show_dashboard']);
    }
}
