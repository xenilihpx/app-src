<?php
if (!isset($OfferApi)) { include_once("../../integrated/setup.php"); }
include_once(BASEPATH . '/src/JsonTranslateCollector.php');
$collector_sh = new JsonCollector(
  targetLanguage: $OfferApi->targetLanguage,
  pageName: "checkout-shipping"
);

$country="fi";
?>
<style>
#fi-shipping-form .fi-zip-city-row { margin-left: -6px; margin-right: -6px; }
#fi-shipping-form .fi-zip-city-row > [class*="col-"] { padding-left: 6px; padding-right: 6px; }
/* Postal-code column: at least 40% / 120px so "Postinumero" stays on one line at 375px */
#fi-shipping-form .fi-zip-col { min-width: 120px; }
#fi-shipping-form .fi-zip-col .cart-input-label { white-space: nowrap; }
/* Blocking (orange) - street-only Places pick, house number missing */
#fi-shipping-form .fi-house-hint { color: #b45309; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 4px; font-size: 0.85em; padding: 6px 8px; margin-top: 6px; }
/* Non-blocking (grey) - full Places pick, staircase/apartment may still be needed */
#fi-shipping-form .fi-apartment-hint { color: #6b6b6b; background: #f5f5f5; border: 1px solid #dcdcdc; border-radius: 4px; font-size: 0.85em; padding: 6px 8px; margin-top: 6px; }
</style>

<div id="fi-shipping-form">
    <!-- Katuosoite - ONE line: street, house number, then staircase letter + apartment number
         (Mannerheimintie 12 B 34). Google Places Autocomplete binds to #fields_address1
         (src/common/js/address.google.autocomplete.js). Works as a plain input if Places doesn't load. -->
    <div class="mb-3">
        <label class="p cart-input-label" for="fields_address1"><?= $collector_sh->translate("street_address_".$country, "Street address") ?></label>
        <input id="fields_address1" name="address 1" class="cart-input p" value="" type="text" autocomplete="off" placeholder="<?= $collector_sh->translate("p_street_address_".$country, "e.g. Mannerheimintie 12 B 34") ?>" required="required">
        <!-- Blocking: the picked Places result has no street_number -->
        <div id="fi_house_hint" class="p fi-house-hint" style="display:none;"><?= $collector_sh->translate("house_number_hint_".$country, "Please add the house number. e.g. Mannerheimintie 12") ?></div>
        <!-- Non-blocking: Places never returns the staircase/apartment part ("B 34") -->
        <div id="fi_apartment_hint" class="p fi-apartment-hint" style="display:none;"><?= $collector_sh->translate("apartment_hint_".$country, "Add the staircase and apartment number if you live in an apartment building. e.g. Mannerheimintie 12 B 34") ?></div>
    </div>

    <!-- Postinumero + Postitoimipaikka on one row -->
    <div class="row align-items-start fi-zip-city-row">
        <div class="col-5 fi-zip-col">
            <div class="mb-3">
                <label class="p cart-input-label" for="fields_zip"><?= $collector_sh->translate("postal_code_".$country, "Postal code") ?></label>
                <input id="fields_zip" name="zip" class="cart-input p" value="" type="text" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" autocomplete="postal-code" placeholder="<?= $collector_sh->translate("p_postal_code_".$country, "e.g. 00100") ?>" required="required">
            </div>
        </div>
        <div class="col">
            <div class="mb-3">
                <label class="p cart-input-label" for="fields_city"><?= $collector_sh->translate("city_".$country, "Town / city") ?></label>
                <input id="fields_city" name="city" class="cart-input p" value="" type="text" autocomplete="address-level2" placeholder="<?= $collector_sh->translate("p_city_".$country, "e.g. Helsinki") ?>" required="required">
            </div>
        </div>
    </div>

    <!-- Finnish addresses have no Address 2 and no state: shipAddress2 and shipState are always
         empty. The hidden, optional #fields_state stays only because the shared checkout JS expects it. -->
    <div class="mb-3 d-none">
        <select id="fields_state" name="state" class="cart-input p" optional>
            <option value=""></option>
        </select>
    </div>
    <input type="hidden" id="fi_place_id" value="">
    <input type="hidden" id="fi_entry_mode" value="manual">
</div>

<script>
(function () {
    var form = document.getElementById('fi-shipping-form');
    var street = document.getElementById('fields_address1');
    var zip = document.getElementById('fields_zip');
    var city = document.getElementById('fields_city');
    var state = document.getElementById('fields_state');
    var placeId = document.getElementById('fi_place_id');
    var entryMode = document.getElementById('fi_entry_mode');
    var houseHint = document.getElementById('fi_house_hint');
    var apartmentHint = document.getElementById('fi_apartment_hint');

    // Street text Places returned when the pick had NO street_number - '' otherwise. Submit is
    // blocked while the street still equals it (covers street names that contain digits, which
    // would otherwise pass the "must contain a digit" check).
    var bareStreet = '';

    // Validation messages come from src/system/<lang>.js; English fallback for languages that
    // haven't been run through src/systemLangTranslator.php yet.
    var FALLBACK = {
        invalid_street_fi: 'Enter the street address and house number.',
        invalid_house_number_fi: 'Please add the house number.',
        invalid_zip_fi: 'Enter a 5-digit postal code.',
        invalid_city_fi: 'Enter the town or city.'
    };
    function msg(key) {
        return (window.i18nData && window.i18nData[key]) || FALLBACK[key] || key;
    }

    // Same "<span class='error-message'>" markup the rest of the checkout uses. Self-contained
    // because the shared form_obj isn't reliably reachable from this dynamically-loaded partial.
    function inlineError(field, valid, text) {
        var next = field.nextElementSibling;
        if (next && next.classList && next.classList.contains('error-message')) next.parentNode.removeChild(next);
        field.classList.toggle('error', !valid);
        field.classList.toggle('valid', valid);
        if (!valid) {
            var span = document.createElement('span');
            span.className = 'error-message';
            span.style.color = 'red';
            span.style.fontSize = '14px';
            span.textContent = text;
            field.parentNode.insertBefore(span, field.nextSibling);
        }
        return valid;
    }

    function clearError(field) {
        var next = field.nextElementSibling;
        if (next && next.classList && next.classList.contains('error-message')) next.parentNode.removeChild(next);
        field.classList.remove('error');
    }

    function isBareStreet() {
        return bareStreet !== '' && street.value.trim() === bareStreet;
    }

    // Orange (blocking) while a street-only pick still lacks the house number; grey (non-blocking)
    // while the address is a Places pick with a house number. Neither shows for manual entry.
    function updateHints() {
        var bare = isBareStreet();
        houseHint.style.display = bare ? '' : 'none';
        apartmentHint.style.display = (!bare && entryMode.value === 'places') ? '' : 'none';
    }

    function digitsOnly(value) {
        return String(value || '').replace(/\D/g, '').slice(0, 5);
    }

    function validateStreet() {
        var value = street.value.trim();
        if (value === '') return inlineError(street, false, msg('invalid_street_fi'));
        var ok = /\d/.test(value) && !isBareStreet();
        return inlineError(street, ok, msg('invalid_house_number_fi'));
    }

    function validateZip() {
        return inlineError(zip, /^\d{5}$/.test(zip.value.trim()), msg('invalid_zip_fi'));
    }

    function validateCity() {
        return inlineError(city, city.value.trim() !== '', msg('invalid_city_fi'));
    }

    function component(place, type) {
        var list = (place && place.address_components) || [];
        for (var i = 0; i < list.length; i++) {
            if (list[i].types && list[i].types.indexOf(type) !== -1) return list[i].long_name || '';
        }
        return '';
    }

    // Street = route + " " + street_number; Postal code = postal_code (digits, 5);
    // Town = locality, else postal_town, else administrative_area_level_2.
    function applyPlace(place) {
        var route = component(place, 'route');
        var number = component(place, 'street_number');
        var postcode = digitsOnly(component(place, 'postal_code'));
        var town = component(place, 'locality') || component(place, 'postal_town') || component(place, 'administrative_area_level_2');

        street.value = (route + (number ? ' ' + number : '')).trim();
        zip.value = postcode;
        city.value = town;
        state.value = ''; // shared autocomplete fills administrative_area_level_1 - FI ships without a state
        placeId.value = (place && place.place_id) || '';
        entryMode.value = 'places';
        bareStreet = (route && !number) ? street.value : '';

        clearError(street);
        if (zip.value) clearError(zip);
        if (city.value) clearError(city);
        updateHints();

        // Back to the street either way: to add the house number (street-only pick), or the
        // staircase + apartment number (full pick - Places never returns "B 34").
        street.focus();
        try { street.setSelectionRange(street.value.length, street.value.length); } catch (e) {}
    }

    // Picked from Google Places (dispatched by src/common/js/address.google.autocomplete.js after
    // its own fill; applyPlace() then sets the FI fields from the raw place).
    street.addEventListener('address:picked', function (e) {
        var d = e.detail || {};
        if (d.place) applyPlace(d.place);
    });

    // Programmatic fills don't fire 'input', so this is customer typing only.
    // Postal code and Town are always kept.
    street.addEventListener('input', function () {
        // Adding the house number to a street-only pick keeps the pick.
        if (bareStreet !== '' && street.value.trim().indexOf(bareStreet) === 0) {
            if (!isBareStreet()) clearError(street);
            updateHints();
            return;
        }
        // Any other edit (incl. after a full pick) is manual entry.
        bareStreet = '';
        if (entryMode.value !== 'manual') {
            entryMode.value = 'manual';
            placeId.value = '';
        }
        updateHints();
    });

    // Delayed so clicking a suggestion (which blurs the field first) isn't flagged before the pick lands.
    street.addEventListener('blur', function () {
        setTimeout(function () { if (street.value.trim() !== '') validateStreet(); }, 300);
    });

    zip.addEventListener('input', function () {
        var cleaned = digitsOnly(this.value);
        if (cleaned !== this.value) this.value = cleaned;
    });
    zip.addEventListener('blur', function () { if (zip.value.trim() !== '') validateZip(); });
    city.addEventListener('blur', function () { if (city.value.trim() !== '') validateCity(); });

    function isActive() {
        return document.body.contains(form);
    }

    // true/false for the submit handler; marks invalid fields.
    window.validateFiShipping = function () {
        if (!isActive()) return true;
        var ok = validateStreet();
        ok = validateZip() && ok;
        ok = validateCity() && ok;
        return ok;
    };

    window.getFiShippingPayload = function () {
        return {
            street_address: street.value.trim(),
            city: city.value.trim(),
            postal_code: zip.value.trim(),
            country: 'FI',
            place_id: placeId.value,
            entry_mode: entryMode.value
        };
    };

    // Label/email block, e.g. "Mannerheimintie 12 B 34\n00100 HELSINKI\nSUOMI"
    window.formatFiAddress = function () {
        var p = window.getFiShippingPayload();
        return [
            p.street_address,
            (p.postal_code + ' ' + p.city.toUpperCase()).trim(),
            'SUOMI'
        ].join('\n');
    };

    // Picked up by form_obj.validateForm() in src/common/js/integrated.js on submit.
    window.validateShippingForm = window.validateFiShipping;
})();
</script>
<?php $collector_sh->saveTranslation(); ?>
