# UPGRADE FROM 3.5.1 TO 3.5.2

1. The `sylius_mollie_shop_payum` route (`GET /{_locale}/complete-payment`) now requires a signed URL.
   The return address the plugin hands to Mollie for QR-code payments and for payments configured
   through the Shop API is signed with Symfony's `UriSigner`, and the route answers `HTTP 404` to any
   request whose signature is missing or does not match, before the order is loaded.

   - Payments started before the upgrade carry an unsigned return address. Their status is still
     updated by the webhook, but the customer coming back from Mollie lands on a `404` page.
   - The signature covers the whole address, query string included. Do not append parameters to the
     `redirectUrl` returned by the Shop API payment configuration endpoint.
   - If you build links to this route yourself, sign them with the `uri_signer` service.

1. Constructor changes:

   - `Sylius\MolliePlugin\Controller\Shop\PayumController`,
     `Sylius\MolliePlugin\Controller\Shop\QrCodeAction` and
     `Sylius\MolliePlugin\Api\MolliePaymentConfigurationProvider` take a
     `Symfony\Component\HttpFoundation\UriSigner` as a new last argument.

   If you have overridden these service definitions, add the `uri_signer` service to their arguments.

# UPGRADE FROM 3.5.0 TO 3.5.1

1. Run `yarn install` and `yarn build` to rebuild the shop assets. The bundled
   `assets/shop/js/mollie/app.js` has changed and the QR code removal fix does not take effect
   until it is rebuilt.

   Only the `remove-code` call is affected: the order token it sends is now read from
   `window.location.pathname` instead of `window.location.href`. The `get-code` and `thank-you`
   endpoints keep using `orderId`. If you have overridden `app.js`, apply the same change to
   `isOrderSummaryPage()` and `extractOrderToken()`.
