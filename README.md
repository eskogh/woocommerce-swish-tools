# Swish WooCommerce Tools

This repository contains two complementary plugins for WooCommerce in Sweden:

## 1. Swish Privatpersoner (Gateway)

A lightweight payment gateway for **Swish Privatpersoner**:

- Generates a Swish QR for each order
- Keeps order in **Pending** until you manually verify
- Supports shortcodes (`[swish_qr]`, `[swish_number]`, `[swish_instruction]`) and Gutenberg blocks
- Optional fee/discount per Swish payment
- Hides COD shipping when Swish is selected

📂 Located in: [`swish-privatpersoner/`](swish-privatpersoner/)

See its [readme.txt](swish-privatpersoner/readme.txt) for details.

---

## 2. Swish Checker (CSV Reconciliation)

Because **Swish Privatpersoner** has no API/webhook, this plugin lets you reconcile payments by uploading your **bank’s CSV export**:

- Admin page under **WooCommerce → Swish checker**
- Accepts CSV via upload, Media Library, or paste
- Auto-detects or lets you map **Date / Amount / Order number**
- Dry run preview (safe by default)
- Apply updates to mark orders as **Processing**
- Saves `_swish_payment_date` and `_swish_payment_amount` meta
- Matches by WooCommerce order ID or custom order numbers
- Handles Swedish formats (`12 345,67 kr`, `20 september 2025`)

📂 Located in: [`swish-checker/`](swish-checker/)

See its [readme.txt](swish-checker/readme.txt) for details.

---

## Repository Structure

```
swish-privatpersoner-repo/
├─ README.md              # this file
├─ LICENSE
├─ .gitignore
├─ swish-privatpersoner/  # gateway plugin
│   ├─ swish-privatpersoner.php
│   ├─ readme.txt
│   └─ uninstall.php
└─ swish-checker/         # CSV reconciliation plugin
    ├─ swish-checker.php
    └─ readme.txt
```

---

## License

GPL-2.0+
