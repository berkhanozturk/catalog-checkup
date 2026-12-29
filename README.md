# Catalog Checkup for WooCommerce

[![Latest release](https://img.shields.io/github/v/release/kiajahan/catalog-checkup)](https://github.com/kiajahan/catalog-checkup/releases/latest)
[![Tests](https://github.com/kiajahan/catalog-checkup/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/kiajahan/catalog-checkup/actions/workflows/tests.yml)
[![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE)

Find WooCommerce products customers cannot buy. Catalog Checkup flags missing prices, broken buy links and invalid discounts, then groups the results by urgency.

[Install](#install) · [Read the report](#read-the-report) · [All checks](#what-it-checks) · [Add a custom check](#add-your-own-check)

![A catalog scan finds three urgent problems. The report links directly to a ceramic bowl set with no price.](.github/media/demo.gif)

The checks run locally on your WooCommerce data. They leave product details unchanged and send no catalog data to external services. No account is required. All features are free.

## Install

Requires WordPress 6.5+, WooCommerce 8.0+ and PHP 7.4+.

1. [Open the latest release](https://github.com/kiajahan/catalog-checkup/releases/latest) and download `catalog-checkup-<version>.zip` under **Assets**.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, select the ZIP, install it and activate the plugin.
3. Open **WooCommerce → Catalog Checkup** and click **Check all products**.

Available in English and Persian (فارسی), with right-to-left support.

## Read the report

Start with **Problems**. For example, WooCommerce hides the purchase button on a product with no price. Choose **Edit product**, enter the price and save. Catalog Checkup checks the product again when you save it.

Work through **Warnings** next. You can hide individual **Tips** and restore them later. Problems and warnings always stay visible.

Use **Download for Excel** to share an `.xlsx` file with one row per finding and links back to the products.

<details>
<summary>View the full sample report</summary>

![The report: how the shop is doing, what was found by urgency, then the products to fix](docs/screenshots/report.png)

</details>

## What it checks

**Problems** (customers cannot buy it, or it is shown wrongly)

- No price, or a variable product where no variation has a price
- A sale price that is not lower than the regular price
- An external or affiliate product whose buy button has no link, or a link that cannot work, such as `#`

**Warnings** (it looks unfinished, or something does not add up)

- The price is 0, or some variations have no price
- A sale that ended, but the product is still sold at the sale price
- No name, or a name of only spaces or HTML tags
- No image, or an image that was deleted from the Media Library
- No category, no description, or an empty grouped product
- Text an AI chatbot wrote to you instead of to customers, such as "Sure! Here is a product description:" (English and Persian)
- Stock: no quantity, negative, "In stock" with nothing left, or "Out of stock" with items left

**Tips**

- A very short description, an image without alternative text, no SKU, the same name as another product, a buy button that goes to a search page, or an external product with no price

After the first scan, checks run when you save a product. Visitors never trigger a scan.

Prefer to look by hand first? Read [5 WooCommerce product mistakes that quietly cost you sales](docs/5-woocommerce-product-mistakes.md).

## Add your own check

```php
// Warn about products without a weight.
add_filter( 'catalogcheckup_product_issues', function ( $issues, $product ) {
	if ( $product->is_type( 'simple' ) && ! $product->is_virtual() && ! $product->has_weight() ) {
		$issues[] = array( 'my_no_weight', 'warn', array() ); // error, warn or info
	}
	return $issues;
}, 10, 2 );

add_filter( 'catalogcheckup_issue_message', function ( $text, $issue ) {
	return 'my_no_weight' === $issue[0] ? 'No weight, so shipping cannot be calculated.' : $text;
}, 10, 2 );
```

`catalogcheckup_product_facts` changes what the built-in checks see, for example to read a price kept by another plugin.

## For developers

```
includes/class-catalogcheckup-rules.php   the checks, plain PHP without WordPress
includes/class-catalogcheckup-check.php   reads products and stores results
includes/class-catalogcheckup-admin.php   the report screen
includes/class-catalogcheckup-xlsx.php    writes the Excel file
tests/                         tests for the checks, and for a real shop
tools/                         translation files and the zip
```

```
php tests/test-rules.php
php tests/test-xlsx.php
php tests/integration/run.php /path/to/wordpress/wp-load.php   # local test site only
python tools/build_translations.py                              # after changing a text
python tools/build-zip.py
```

## Contributing

Bug reports, translations, tests and code are welcome, in English or Persian. Start with [CONTRIBUTING.md](CONTRIBUTING.md). Everyone taking part follows the [Code of Conduct](CODE_OF_CONDUCT.md). Please report security problems privately, as described in [SECURITY.md](SECURITY.md).

From the same author: [Rival Price Watch](https://github.com/kiajahan/rival-price-watch), which tracks competitor prices for WooCommerce products.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
