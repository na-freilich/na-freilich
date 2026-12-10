# 1.0.0
- Product flag `nf_price_on_request` (checkbox, inherited by variants) hides the price and add-to-cart button
- Optional setting: treat a unit price of 0 as price on request (off by default)
- Product detail: "Request price" button opens a modal with an inquiry form (name, email, company, phone, message, privacy)
- Modal shows the product name and number as a read-only field; product data is sent with the inquiry and used in the mail templates
- Listing and search: price label "Price on request", listing uses the standard Details button
- Shop notification mail plus optional customer confirmation; recipients, BCC and confirmation are configurable per sales channel
- Cart processor removes flagged products so they cannot stay in the cart
- Mail templates are created on install and not overwritten on plugin update
