## PSP Gateway (Stripe → Kraken Auto-Buy + Withdraw)

Accept Stripe Checkout payments in WordPress and automatically buy crypto on Kraken and withdraw it to a saved withdrawal address. The success page shows the Kraken withdrawal reference and, when available, the blockchain TXID.

## Features
- Stripe Checkout via secure WordPress REST endpoints and nonces
- Optional one-click “Payment Link” generation
- Webhook-driven fiat→crypto auto-flow:
  - Market buy on Kraken for a target asset (BTC/ETH)
  - Withdraw to a pre-saved Kraken withdrawal address
- Success page displays Kraken withdraw reference and blockchain TXID (once available)

## Requirements
- WordPress 6.0+
- PHP 7.4+
- A Stripe account (Test or Live)
- A Kraken account with API Key that has permissions:
  - Add Order (trade)
  - Withdraw Funds
  - Query Funds (recommended)

## Installation
1. Upload the `psp` folder as a WordPress plugin (or place it in `wp-content/plugins/psp`).
2. In WordPress Admin → Plugins, activate “PSP Gateway”.
3. Ensure permalinks are enabled so REST endpoints are accessible (Settings → Permalinks).

## Configuration
Open WordPress Admin → Settings → PSP Gateway.

- Stripe Secret Key
  - From Stripe Dashboard → Developers → API keys → Secret key.
  - Use `sk_test_...` in Test mode and `sk_live_...` in Live.

- Stripe Webhook Signing Secret
  - Create an endpoint in Stripe to point at: `https://YOUR-DOMAIN/wp-json/psp/v1/stripe-webhook`
  - Subscribe to at least the `checkout.session.completed` event.
  - Copy the Signing secret starting with `whsec_...` from the endpoint and paste it here.

- Crypto Provider
  - Choose `Kraken`.

- Crypto API Key / Crypto API Secret (Kraken)
  - Kraken → Security → API → Add key
  - Enable permissions: Add Order, Withdraw Funds (and Query Funds recommended)
  - Copy the API Key and Private Key (Secret) and paste here.

- Target Asset
  - Asset to purchase, e.g. `BTC` or `ETH`.

- Withdraw Address / Key (Kraken)
  - Kraken requires a pre-saved withdrawal address “key name” (label), not a raw blockchain address.
  - Kraken → Funding → Withdraw → Add address → save and approve; copy the Key name and paste here.

Save changes.

## Pages and Shortcodes
- Success page: create a page whose slug is `payment-success` and add shortcode:
  
  ```
  [psp_payment_success]
  ```

  The plugin redirects here after successful Checkout. It shows Kraken withdraw reference and TXID (once available).

- Cancel page: create a simple page whose slug is `payment-cancel` (linked if the user cancels at Checkout).

- Payment button(s): add this shortcode to any page or post:

  ```
  [psp_pay amount="25" description="My product"]
  ```

  - “Pay (Checkout)” starts Stripe Checkout.
  - “Get Payment Link” generates a shareable Stripe Payment Link.

## How It Works
1. You render `[psp_pay]` which posts to secure REST endpoints to create a Stripe Checkout Session or Payment Link.
2. After payment, Stripe calls your webhook at `wp-json/psp/v1/stripe-webhook`.
3. The webhook:
   - Reads your settings (asset, withdraw key)
   - Places a market buy on Kraken for the paid USD amount
   - Initiates a withdrawal to your saved Kraken withdrawal key name
   - Stores a record keyed by Stripe `session_id` with the Kraken withdraw reference
   - Attempts to fetch withdraw status to attach the blockchain TXID if available
4. The success page `[psp_payment_success]` pulls and displays this record; if TXID isn’t present yet, it attempts a fresh Kraken status fetch before rendering.

## Testing (Stripe Test Mode)
- Use Stripe Test mode and test cards (e.g. `4242 4242 4242 4242`).
- Provide a valid Kraken API key with Test-appropriate precautions. Kraken itself does not have a sandbox; use small amounts and be cautious.

## Troubleshooting
- I see “Blockchain TXID: Pending”
  - Kraken may take time to publish the TXID after initiating a withdrawal. Refresh the success page after a short delay.
  - Confirm the Kraken API key has Withdraw permissions and the “Withdraw Address / Key” matches the saved address key name.
  - Check Kraken Funding → Withdraw → History and look up the `refid` shown on the success page.

- I see an error under Crypto Transfer on the success page
  - The plugin now surfaces Kraken errors captured during the webhook. Fix the cause (permissions, asset code, withdraw key name) and retry.

- No webhook events received
  - Verify your Stripe webhook endpoint URL and that it’s publicly reachable: `https://YOUR-DOMAIN/wp-json/psp/v1/stripe-webhook`
  - Ensure the Signing secret (`whsec_...`) in settings matches the endpoint used by Stripe.

## Security Notes
- Store API keys and secrets only in the plugin settings; WordPress stores them in the database.
- For Kraken, use IP whitelisting for the API key when possible.
- Use a separate Kraken API key for this integration with only required permissions.
- Keep WordPress, themes, and plugins updated.

## Developer Notes
- Main plugin loader: `psp-gateway.php`
- Gateway and REST endpoints: `includes/class-psp-gateway.php`
- Kraken client: `includes/class-psp-crypto.php`
- Shortcodes: `includes/shortcodes.php`
- Frontend script: `js/psp.js`

### REST endpoints
- Create Checkout Session: `POST /wp-json/psp/v1/create-session`
- Create Payment Link: `POST /wp-json/psp/v1/create-payment-link`
- Stripe Webhook: `POST /wp-json/psp/v1/stripe-webhook`

### Events used
- Stripe: `checkout.session.completed`

## License
This project is provided as-is without warranty. Review and adapt to your compliance requirements before production use.


