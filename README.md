# Catalog Checkup for WooCommerce

Finds the products in your shop that need fixing: no price, a buy button with no link, a sale price that is not lower, no image, stock that does not add up, and more. Click one button and see what to fix first.

It reads **only your own WooCommerce data**. It visits no website, sends nothing anywhere and changes nothing. There is no account and no paid version.

![The report: how the shop is doing, what was found by urgency, then the products to fix](docs/screenshots/report.png)

## What it checks

**Problems** (customers cannot buy it, or it is shown wrongly)

- No price, or a variable product where no variation has a price
- A sale price that is not lower than the regular price
- An external or affiliate product whose buy button has no link, or a link that cannot work, such as `#`

**Warnings** (it looks unfinished, or something does not add up)

- The price is 0, or some variations have no price
- A sale that ended, but the product is still sold at the sale price
- No image, or an image that was deleted from the Media Library
- No category, no description, or an empty grouped product
- Text an AI chatbot wrote to you instead of to customers, such as "Sure! Here is a product description:" (English and Persian)
- Stock: no quantity, negative, "In stock" with nothing left, or "Out of stock" with items left

**Tips**

- A very short description, an image without alternative text, no SKU, the same name as another product, a buy button that goes to a search page, or an external product with no price

A tip that does not matter for your shop can be hidden, and shown again later. Problems and warnings always stay visible.

**Download for Excel** gives you the report as an `.xlsx` file, with one row per thing found and links to each product, to filter, print or send to someone.

After the first check, a product is checked again each time you save it. Nothing runs for your visitors.

Prefer to look by hand first? Read [5 WooCommerce product mistakes that quietly cost you sales](docs/5-woocommerce-product-mistakes.md).

## Install

1. Download the latest `catalog-checkup-x.y.z.zip` from [Releases](https://github.com/kiajahan/catalog-checkup/releases).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and activate it.
3. Go to **WooCommerce → Catalog Checkup** and click **Check all products**.

Needs WordPress 6.5+, PHP 7.4+ and WooCommerce 8.0+. In English and Persian (فارسی), with right-to-left screens.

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
