# UPGRADE FROM 3.5.0 TO 3.5.1

1. Run `yarn install` and `yarn build` to rebuild the shop assets. The bundled
   `assets/shop/js/mollie/app.js` has changed and the QR code removal fix does not take effect
   until it is rebuilt.

   Only the `remove-code` call is affected: the order token it sends is now read from
   `window.location.pathname` instead of `window.location.href`. The `get-code` and `thank-you`
   endpoints keep using `orderId`. If you have overridden `app.js`, apply the same change to
   `isOrderSummaryPage()` and `extractOrderToken()`.
