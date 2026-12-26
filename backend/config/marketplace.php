<?php

/**
 * Easy Zay launch decisions (Smith approved all recommendations
 * 2026-12-26, competitor audit Group D):
 * - Niche A: one city + narrow category first (Yangon +
 *   phone accessories / secondhand electronics), seller 20-50.
 * - Trust: COD-only (no wallet, no escrow claim), verified seller
 *   gate stays, in-app dispute case with a 7-day window.
 * - Commission: 0% at launch (Facebook selling is free).
 * Values are env-overridable so Smith can change them without code.
 */
return [
    'launch_city' => env('MARKETPLACE_LAUNCH_CITY', 'Yangon'),
    'launch_categories' => array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'MARKETPLACE_LAUNCH_CATEGORIES',
            'phone-accessories,secondhand-electronics'
        ))
    )),
    'commission_percent' => (float) env('MARKETPLACE_COMMISSION_PERCENT', 0),
    'cod_only' => (bool) env('MARKETPLACE_COD_ONLY', true),
    'dispute_window_days' => (int) env('MARKETPLACE_DISPUTE_WINDOW_DAYS', 7),
];
