<?php
defined('ABSPATH') || exit;

final class WUTM_Manual_Invoice_Service {
    const META = [
        'number' => '_wutm_mi_number',
        'status' => '_wutm_mi_status',
        'date' => '_wutm_mi_date',
        'note' => '_wutm_mi_note',
        'revision' => '_wutm_mi_revision',
        'actor' => '_wutm_mi_actor',
        'changed_at' => '_wutm_mi_changed_at',
    ];

    const STATUS = [
        'pending' => '未開立',
        'issued' => '已開立',
        'void' => '已作廢',
        'exempt' => '無須開立',
    ];

    const CHECKOUT = [
        'type' => ['發票類型', '_einvoice_type'],
        'tax_id' => ['統一編號', '_einvoice_tax_id'],
        'company' => ['公司名稱', '_einvoice_company_name'],
        'carrier' => ['手機載具', '_einvoice_mobile_carrier'],
        'donation' => ['捐贈碼', '_einvoice_donate_code'],
    ];

    public static function empty_state(): array {
        return ['number' => '', 'status' => 'pending', 'date' => '', 'note' => '', 'revision' => 0, 'actor' => 0, 'changed_at' => ''];
    }

    public static function state(WC_Order $order): array {
        $state = self::empty_state();
        foreach (array_keys(self::META) as $field) {
            $value = self::field($order, $field);
            if (is_scalar($value) && $value !== '') {
                $state[$field] = is_int($state[$field]) ? (int) $value : (string) $value;
            }
        }
        return $state;
    }

    public static function field(WC_Order $order, string $field): string {
        $value = $order->get_meta(self::META[$field], true, 'edit');
        if (!is_scalar($value)) {
            return '';
        }
        // HPOS writes a raw value to the posts backup through WordPress APIs that unslash it.
        if ($field === 'note') {
            $decoded = base64_decode((string) $value, true);
            return $decoded === false ? '' : $decoded;
        }
        return (string) $value;
    }

    public static function checkout(WC_Order $order, string $field): string {
        [$label, $fallback] = self::CHECKOUT[$field];
        $value = $order->get_meta($label, true, 'edit') ?: $order->get_meta($fallback, true, 'edit');
        if ($field === 'type' && is_string($value)) {
            $value = ['personal' => '個人', 'company' => '公司', 'donate' => '捐贈'][$value ?: ''] ?? $value;
        }
        return is_scalar($value) ? (string) $value : '';
    }

    public static function providers(WC_Order $order): array {
        $providers = [];
        foreach (['_wooecpay_invoice_no' => '綠界', '_ezpay_invoice_number' => 'EZPAY'] as $key => $label) {
            $number = $order->get_meta($key, true, 'edit');
            if (is_scalar($number) && trim((string) $number) !== '') {
                $providers[] = $label;
            }
        }
        return $providers;
    }

    public static function number(string $value): string {
        $value = strtoupper(trim($value));
        $value = preg_replace('/[\p{Z}\s]+/u', '', $value) ?? '';
        if (preg_match('/^([A-Z]{2})[-‐‑–－]([0-9]{8})$/uD', $value, $matches)) {
            return $matches[1] . $matches[2];
        }
        return $value;
    }

    public static function valid_date(string $date): bool {
        return preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            && (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function identity(string $number, string $date): string {
        $period = substr($date, 0, 4) . '-' . intdiv((int) substr($date, 5, 2) - 1, 2);
        return '_wutm_mi_claim_' . hash('sha256', $period . '|' . $number);
    }

    public static function validate(array $input, array $previous, bool $strict): array {
        $next = [
            'number' => self::number($input['number']),
            'status' => sanitize_key($input['status']),
            'date' => trim($input['date']),
            'note' => sanitize_textarea_field($input['note']),
        ];
        $reason = sanitize_textarea_field($input['reason']);
        if (!isset(self::STATUS[$next['status']]) || strlen($next['note']) > 4000 || strlen($reason) > 1500) {
            throw new DomainException('請確認狀態、備註與異動原因的長度。', 422);
        }
        $with_invoice = in_array($next['status'], ['issued', 'void'], true);
        $status_changed = $previous['status'] !== $next['status'];
        $same_identity = $next['number'] === $previous['number'] && $next['date'] === $previous['date'];
        if ($previous['status'] === 'issued' && (!$with_invoice || !$same_identity)) {
            throw new DomainException('已開立的發票需先以原號碼與日期登錄作廢，才可更換或清空。', 422);
        }
        if ($next['status'] === 'void' && (!$same_identity || !in_array($previous['status'], ['issued', 'void'], true))) {
            throw new DomainException('只能以原號碼及原開立日期登錄已開立發票的作廢。', 422);
        }
        if ($status_changed && ($next['status'] === 'void' || $previous['status'] === 'void') && $reason === '') {
            throw new DomainException('請填寫作廢或作廢後重新登錄的原因。', 422);
        }
        if (!$with_invoice) {
            $next['number'] = '';
            $next['date'] = '';
        } elseif (!self::valid_date($next['date']) || !preg_match('/^[A-Z0-9][A-Z0-9.\/_-]{0,63}$/D', $next['number'])) {
            throw new DomainException('請輸入有效的開立日期與發票號碼。', 422);
        } elseif ($strict && (!$same_identity || $previous['status'] !== $next['status']) && $next['status'] === 'issued'
            && !preg_match('/^[A-Z]{2}[0-9]{8}$/D', $next['number'])) {
            throw new DomainException('發票號碼須為兩碼英文字母及八碼數字，例如 AB00001234。', 422);
        }
        return [$next, $reason];
    }
}
