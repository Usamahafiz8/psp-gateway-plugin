# Payment Options and 3D Secure Alternatives

## Understanding the "2D Secure" Issue

**There is no such thing as "2D Secure"** in the payment industry. The actual payment security standards are:

- **3D Secure (3DS)** - Original standard
- **3D Secure 2 (3DS2)** - Current modern standard
- **No authentication** - Some payments don't require additional authentication

## Alternative Payment Methods (No 3D Secure)

If your client wants to avoid 3D Secure authentication, here are payment methods that typically bypass it:

### Bank Transfers & Direct Debits
- **SEPA Direct Debit** (Europe)
- **BACS Direct Debit** (UK)
- **US Bank Account** transfers

### Local Payment Methods
- **iDEAL** (Netherlands)
- **Sofort** (Germany)
- **Bancontact** (Belgium)
- **EPS** (Austria)
- **GiroPay** (Germany)
- **Przelewy24** (Poland)
- **BLIK** (Poland)
- **PayNow** (Singapore)
- **PromptPay** (Thailand)
- **FPX** (Malaysia)
- **OXXO** (Mexico)
- **Boleto** (Brazil)
- **Konbini** (Japan)
- **Multibanco** (Portugal)

## Configuration Options

### 1. Payment Method Selection
In WordPress Admin → Settings → PSP Gateway, you can now select which payment methods to enable:

- Check/uncheck payment methods based on your target markets
- Bank transfers and local payment methods typically don't require 3D Secure
- Cards will still use 3D Secure when required by the issuer
- **Credit/Debit Cards are always available as a fallback**

### 2. 3D Secure Behavior
Control when 3D Secure is required for card payments:

- **Automatic**: Let Stripe decide (default)
- **Always**: Always require 3D Secure
- **Never**: Never require 3D Secure (if possible)

**Note**: Regulatory requirements may override these settings in certain regions.

## Implementation Details

### Current Setup
The plugin now supports:
- Configurable payment methods via admin settings
- 3D Secure behavior control
- Automatic fallback to card payments if other methods fail
- Error handling for unsupported payment methods

### Testing
- Use Stripe test mode to test different payment methods
- Test cards: `4242 4242 4242 4242` (no 3D Secure)
- Test cards: `4000 0025 0000 3155` (requires 3D Secure)

## Recommendations

### For Clients Wanting "2D Secure"
1. **Clarify Requirements**: Ask what specific authentication method they want
2. **Use Bank Transfers**: Enable local bank transfer methods for their region
3. **Configure 3D Secure**: Set to "Never" if cards are still needed
4. **Regional Focus**: Enable only payment methods relevant to their market

### Security Considerations
- Bank transfers are secure but may have longer processing times
- Some payment methods require additional verification steps
- Consider fraud protection for non-3D Secure payments

## Troubleshooting

### Payment Method Not Available
- Check if the payment method is enabled in settings
- Verify the payment method is available in your region
- Ensure your Stripe account supports the payment method

### "Invalid Payment Method Type" Error
If you see an error like "The payment method type provided: [method] is invalid":

1. **Check Stripe Dashboard**: Go to https://dashboard.stripe.com/account/payments/settings
2. **Activate Payment Methods**: Enable the payment methods you want to use
3. **Regional Availability**: Some methods are only available in specific countries
4. **Account Type**: Some methods require specific account types (e.g., Connect accounts)

### Common Payment Method Availability

**Always Available:**
- Credit/Debit Cards (card)

**Common in Europe:**
- SEPA Direct Debit (sepa_debit)
- iDEAL (ideal) - Netherlands
- Sofort (sofort) - Germany
- Bancontact (bancontact) - Belgium
- EPS (eps) - Austria
- GiroPay (giropay) - Germany

**Common in UK:**
- BACS Direct Debit (bacs_debit)

**Common in US:**
- US Bank Account (us_bank_account)

**Regional Methods:**
- Przelewy24 (p24) - Poland
- BLIK (blik) - Poland
- PayNow (paynow) - Singapore
- PromptPay (promptpay) - Thailand
- FPX (fpx) - Malaysia
- OXXO (oxxo) - Mexico
- Boleto (boleto) - Brazil
- Konbini (konbini) - Japan
- Multibanco (multibanco) - Portugal

### 3D Secure Still Triggered
- Some regions require 3D Secure by law
- Card issuers may override your settings
- Use bank transfers to completely avoid 3D Secure

### Testing Issues
- Use Stripe test mode
- Test with different payment methods
- Check Stripe logs for detailed error messages

## Getting Help

If you continue to have issues with specific payment methods:

1. **Check Stripe Documentation**: https://stripe.com/docs/payments/payment-methods
2. **Contact Stripe Support**: For account-specific issues
3. **Test with Cards Only**: Start with just card payments to ensure basic functionality
4. **Enable Methods Gradually**: Add one payment method at a time to identify problematic ones
