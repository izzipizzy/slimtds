# Offer Studio

`editor.html` (opened from `/admin/offer-studio`) chooses which of the 24 layouts, offer texts and images the PopUp plugin rotates. Saving posts to `/admin/plugins/studio`; `App\Plugin\StudioSet` validates the selection and `App\Plugin\PopupRotation` serves it when the studio is enabled, otherwise the built-in `FixedPopups`. Timing, the activity check and campaign opt-in stay with PopUp.

`library.json` holds sample offers and the list of images in `assets/`. Only offers with spins, percentages or a USD entry in `verifiedAmounts` are selectable. `index.html` is the older library browser and preview; it does not configure visitor popups.

Do not add captured copy, partner links or host names here: `tests/Unit/OfferLibraryTest.php` rejects them.

Local preview: `npm run preview:offers`, then http://127.0.0.1:8767/editor.html
