<?php
return [
    'demo_data' => (bool) env('DEMO_DATA', false),
    'fiscal_mode' => env('FISCAL_MODE', 'demo'),
    'fiscal_rate' => 18,
    'nubefact_url' => env('NUBEFACT_URL'),
    'nubefact_token' => env('NUBEFACT_TOKEN'),
    'fiscal_series' => ['invoice' => env('INVOICE_SERIES', 'F001'), 'receipt' => env('RECEIPT_SERIES', 'B001'),
        'credit_invoice' => env('INVOICE_CREDIT_SERIES', 'FC01'), 'credit_receipt' => env('RECEIPT_CREDIT_SERIES', 'BC01')],
    'sequence_base' => ['invoice' => (int) env('INVOICE_LAST_NUMBER', 0), 'receipt' => (int) env('RECEIPT_LAST_NUMBER', 0),
        'credit_invoice' => (int) env('INVOICE_CREDIT_LAST_NUMBER', 0), 'credit_receipt' => (int) env('RECEIPT_CREDIT_LAST_NUMBER', 0)],
];
