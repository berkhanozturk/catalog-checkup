# 5 WooCommerce product mistakes that quietly cost you sales

Some product mistakes are easy to miss. The product page opens, the picture is there, and nothing looks broken. But the customer can't buy, or doesn't get the price you promised.

WooCommerce doesn't collect these in one list. You can find all five with a spreadsheet, though.

## First, export your products

1. In WordPress, go to **Products → All Products** and click **Export**.
2. Leave every setting as it is and click **Generate CSV**.
3. Open the file in Excel, Google Sheets or LibreOffice and turn on filters for the first row.
4. In the **Published** column, keep only `1`. That hides drafts and private products.

The column names below are the English ones. If your WordPress uses another language, they are translated.

## 1. A product with no price

If the regular price is empty, WooCommerce doesn't show the "Add to cart" button. There is no error. The customer sees a product they can't buy.

**Find it:** filter **Type** to every value that starts with "simple" (a virtual product shows as "simple, virtual"), then filter **Regular price** to empty cells. Leave out the "variable" rows. Those are always empty, because the price belongs to each variation.

**Fix it:** add a price. If you don't want to sell the product yet, make it a draft.

## 2. A variation with no price

A T-shirt comes in five sizes and one has no price. By default, WooCommerce treats that variation as unavailable, so the customer can't order that size. The other four work, so the product looks fine when you test it.

**Find it:** filter **Type** to "variation", then filter **Regular price** to empty cells. The **Parent** column tells you which product each one belongs to.

**Fix it:** open the product, go to **Variations** and add the missing price.

## 3. A buy button that goes nowhere

External and affiliate products send the customer to another site. If the link is empty, the product page has no buy button. If somebody typed `#` as a placeholder and forgot about it, the button is there, but it only reloads the page or does nothing useful.

**Find it:** filter **Type** to "external" and look down the **External URL** column. Every cell should start with `https://` or `http://`. This shows missing and unfinished links. To find pages that no longer exist, you have to open the links or use a link checker.

**Fix it:** paste in the full address of the product page.

## 4. "Out of stock" with twelve on the shelf

When you save a product in WooCommerce, the stock status is updated to match the quantity. But some import tools and stock plugins write straight to the database and skip that step. Then the quantity says 12, the status says "Out of stock", and nobody can order.

**Find it:** filter **In stock?** to `0`, then look for rows where **Stock** is above zero. If you have set an "Out of stock threshold" in WooCommerce, use that number instead of zero.

**Fix it:** open the product and click **Update**. WooCommerce works out the status again. If the problem comes back after the next import, the import tool is the cause.

## 5. A sale that never started

You import new prices, and one row has a sale price of 75 and a regular price of 60. WooCommerce only accepts a sale price that is lower than the regular price. When it saves a product like that, it removes the sale price. Customers see the regular price and no "Sale!" label, while your newsletter says there is a discount.

**Find it:** this one doesn't show up as an error, because the wrong number is already gone. Compare the **Sale price** column with your own list of discounted products. An empty cell where you expected a price is your answer.

**Fix it:** enter the correct sale price. If the sale has dates, check those as well.

## Make it a habit

These mistakes usually arrive in groups: after an import, a price update or a new stock plugin. Do the export after each big change, and once a month if your shop is quiet.

If you only have time for one check, do the first one. A product nobody can buy costs you more than a missing picture.

Which mistake do you find most often in your shop?

## Or let a plugin look for you

I made a free, open-source plugin called Catalog Checkup that looks for the first four in one click, along with missing images, categories and descriptions. It reads your products, changes nothing, sends nothing anywhere and needs no account.

It is new and has run on few shops so far, so try it on a staging site first. You can download it from the [releases page](https://github.com/kiajahan/catalog-checkup/releases/latest).

---

*I wrote this article with help from AI. The facts were checked against WooCommerce 11.3, on a local test shop and in its code.*
