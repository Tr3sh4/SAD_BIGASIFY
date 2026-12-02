<?php
/**
 * PayPal configuration.
 * Values come from .env (see config/env.php) — never hardcode secrets here.
 */
require_once __DIR__ . '/env.php';

define('PAYPAL_CLIENT_ID', env('PAYPAL_CLIENT_ID') ?: '');
define('PAYPAL_CLIENT_SECRET', env('PAYPAL_CLIENT_SECRET') ?: '');
// Sandbox by default (matches the client-side SDK's "Sandbox" note on checkout.php).
// Switch to https://api-m.paypal.com in .env once using live PayPal credentials.
define('PAYPAL_API_BASE', env('PAYPAL_API_BASE') ?: 'https://api-m.sandbox.paypal.com');

/**
 * Gets a short-lived OAuth2 access token for PayPal's REST API.
 */
function paypal_get_access_token(): ?string {
    if (!PAYPAL_CLIENT_ID || !PAYPAL_CLIENT_SECRET) return null;

    $ch = curl_init(PAYPAL_API_BASE . '/v1/oauth2/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_USERPWD => PAYPAL_CLIENT_ID . ':' . PAYPAL_CLIENT_SECRET,
        CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $status !== 200) {
        error_log("PayPal token request failed (status $status): $err");
        return null;
    }
    $data = json_decode($resp, true);
    return $data['access_token'] ?? null;
}

/**
 * Verifies a PayPal order ID directly with PayPal's API before it's trusted as
 * proof of payment — confirms the order was actually captured/completed AND
 * that the paid amount matches what we expect (prevents a forged/mismatched
 * payment_reference from being accepted as a free order).
 */
function paypal_verify_order(string $orderId, float $expectedTotal, string $expectedCurrency = 'PHP'): bool {
    $token = paypal_get_access_token();
    if (!$token) return false;

    $ch = curl_init(PAYPAL_API_BASE . '/v2/checkout/orders/' . rawurlencode($orderId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $status !== 200) {
        error_log("PayPal order lookup failed for $orderId (status $status)");
        return false;
    }

    $order = json_decode($resp, true);
    if (($order['status'] ?? '') !== 'COMPLETED') {
        error_log("PayPal order $orderId not completed (status: " . ($order['status'] ?? 'unknown') . ")");
        return false;
    }

    $unit = $order['purchase_units'][0] ?? null;
    $amount = (float) ($unit['amount']['value'] ?? 0);
    $currency = $unit['amount']['currency_code'] ?? '';

    if ($currency !== $expectedCurrency) {
        error_log("PayPal order $orderId currency mismatch: got $currency, expected $expectedCurrency");
        return false;
    }
    // Small tolerance for float rounding — anything more is a real mismatch.
    if (abs($amount - $expectedTotal) > 0.01) {
        error_log("PayPal order $orderId amount mismatch: got $amount, expected $expectedTotal");
        return false;
    }

    return true;
}

