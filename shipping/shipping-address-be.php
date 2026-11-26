<?php
if (!isset($OfferApi)) { include_once("../../integrated/setup.php"); }
include_once(BASEPATH . '/src/JsonTranslateCollector.php');

$collector_sh = new JsonCollector(
  targetLanguage: $OfferApi->targetLanguage,
  pageName: "checkout-shipping"
);

$country="be";
?>
<style>
#be-shipping-form .be-optional { color: #6b6b6b; font-weight: normal; }
#be-shipping-form .be-zip-city-row { margin-left: -6px; margin-right: -6px; }
#be-shipping-form .be-zip-city-row > [class*="col-"] { padding-left: 6px; padding-right: 6px; }
#be-shipping-form .be-house-hint { color: #b45309; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 4px; font-size: 0.85em; padding: 6px 8px; margin-top: 6px; }
</style>

<div id="be-shipping-form">
    <!-- Straat en huisnummer / Rue et numéro - Google Places Autocomplete binds to #fields_address1
         (src/common/js/address.google.autocomplete.js). Works as a plain input if Places doesn't load. -->
    <div class="mb-3">
        <label class="p cart-input-label" for="fields_address1"><?= $collector_sh->translate("street_house_no_".$country, "Street and house number") ?></label>
        <input id="fields_address1" name="address 1" class="cart-input p" value="" type="text" autocomplete="off" placeholder="<?= $collector_sh->translate("p_street_house_no_".$country, "e.g. Kerkstraat 12") ?>" required="required">
        <!-- Shown when the picked Places result has no street_number (customer picked a bare street) -->
        <div id="be_house_hint" class="p be-house-hint" style="display:none;"><?= $collector_sh->translate("house_number_hint_".$country, "Please add the house number. e.g. Kerkstraat 12") ?></div>
    </div>

    <!-- Bus / Boîte (the Belgian box number) -> shipAddress2 -->
    <div class="mb-3">
        <label class="p cart-input-label" for="fields_address2"><?= $collector_sh->translate("box_number_".$country, "Box number") ?> <span class="be-optional"><?= $collector_sh->translate("optional_".$country, "(optional)") ?></span></label>
        <input id="fields_address2" name="address 2" class="cart-input p" value="" type="text" optional placeholder="<?= $collector_sh->translate("p_box_number_".$country, "e.g. bus 3") ?>">
    </div>

    <!-- Postal code + City / commune on one row -->
    <div class="row align-items-start be-zip-city-row">
        <div class="col-5">
            <div class="mb-3">
                <label class="p cart-input-label" for="fields_zip"><?= $collector_sh->translate("postal_code_".$country, "Postal code") ?></label>
                <input id="fields_zip" name="zip" class="cart-input p" value="" type="text" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" autocomplete="postal-code" placeholder="<?= $collector_sh->translate("p_postal_code_".$country, "e.g. 2000") ?>" required="required">
            </div>
        </div>
        <div class="col-7">
            <div class="mb-3">
                <label class="p cart-input-label" for="fields_city"><?= $collector_sh->translate("city_commune_".$country, "City / commune") ?></label>
                <input id="fields_city" name="city" class="cart-input p" value="" type="text" autocomplete="address-level2" placeholder="<?= $collector_sh->translate("p_city_commune_".$country, "e.g. Antwerpen") ?>" required="required">
            </div>
        </div>
    </div>

    <!-- Belgian addresses have no province line - shipState is always empty. The hidden, optional
         #fields_state stays only because the shared checkout JS expects it. -->
    <div class="mb-3 d-none">
        <select id="fields_state" name="state" class="cart-input p" optional>
            <option value=""></option>
        </select>
    </div>
    <input type="hidden" id="be_place_id" value="">
    <input type="hidden" id="be_entry_mode" value="manual">
</div>

<script>
(function () {
    var form = document.getElementById('be-shipping-form');
    var street = document.getElementById('fields_address1');
    var unit = document.getElementById('fields_address2');
    var zip = document.getElementById('fields_zip');
    var city = document.getElementById('fields_city');
    var state = document.getElementById('fields_state');
    var placeId = document.getElementById('be_place_id');
    var entryMode = document.getElementById('be_entry_mode');
    var houseHint = document.getElementById('be_house_hint');

    // Street text Places returned when the pick had NO street_number - '' otherwise. Submit is
    // blocked while the street still equals it (covers street names that contain digits, e.g.
    // "Rue du 4 Août", which would otherwise pass the "must contain a digit" check).
    var bareStreet = '';

    // Validation messages come from src/system/<lang>.js; English fallback for languages that
    // haven't been run through src/systemLangTranslator.php yet.
    var FALLBACK = {
        invalid_street_be: 'Enter the street and house number.',
        invalid_house_number_be: 'Please add the house number.',
        invalid_zip_be: 'Enter a 4-digit postal code.',
        invalid_city_be: 'Enter the city or commune.'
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

    function updateHouseHint() {
        houseHint.style.display = isBareStreet() ? '' : 'none';
    }

    function digitsOnly(value) {
        return String(value || '').replace(/\D/g, '').slice(0, 4);
    }

    function isValidZip(value) {
        if (!/^\d{4}$/.test(value)) return false;
        var n = parseInt(value, 10);
        return n >= 1000 && n <= 9992;
    }

    function validateStreet() {
        var value = street.value.trim();
        if (value === '') return inlineError(street, false, msg('invalid_street_be'));
        var ok = /\d/.test(value) && !isBareStreet();
        return inlineError(street, ok, msg('invalid_house_number_be'));
    }

    function validateZip() {
        return inlineError(zip, isValidZip(zip.value.trim()), msg('invalid_zip_be'));
    }

    function validateCity() {
        return inlineError(city, city.value.trim() !== '', msg('invalid_city_be'));
    }

    function component(place, type) {
        var list = (place && place.address_components) || [];
        for (var i = 0; i < list.length; i++) {
            if (list[i].types && list[i].types.indexOf(type) !== -1) return list[i].long_name || '';
        }
        return '';
    }

    // Street = route + " " + street_number; Postal code = postal_code (4 digits);
    // City = locality, else postal_town, else administrative_area_level_2.
    function applyPlace(place) {
        var route = component(place, 'route');
        var number = component(place, 'street_number');
        var postcode = digitsOnly(component(place, 'postal_code'));
        var locality = component(place, 'locality') || component(place, 'postal_town') || component(place, 'administrative_area_level_2');

        street.value = (route + (number ? ' ' + number : '')).trim();
        zip.value = postcode;
        city.value = locality;
        state.value = ''; // shared autocomplete fills administrative_area_level_1 - BE ships without a province
        placeId.value = (place && place.place_id) || '';
        entryMode.value = 'places';
        bareStreet = (route && !number) ? street.value : '';

        clearError(street);
        if (zip.value) clearError(zip);
        if (city.value) clearError(city);
        updateHouseHint();

        if (bareStreet !== '') {
            // Send the customer straight back to the street to type the house number.
            street.focus();
            try { street.setSelectionRange(street.value.length, street.value.length); } catch (e) {}
        }
    }

    // Picked from Google Places (dispatched by src/common/js/address.google.autocomplete.js after
    // its own fill; applyPlace() then sets the BE fields from the raw place).
    street.addEventListener('address:picked', function (e) {
        var d = e.detail || {};
        if (d.place) applyPlace(d.place);
    });

    // Programmatic fills don't fire 'input', so this is customer typing only. Postal code and City are kept.
    street.addEventListener('input', function () {
        // Adding the house number to a street-only pick keeps the pick.
        if (bareStreet !== '' && street.value.trim().indexOf(bareStreet) === 0) {
            updateHouseHint();
            if (!isBareStreet()) clearError(street);
            return;
        }
        bareStreet = '';
        updateHouseHint();
        if (entryMode.value !== 'manual') {
            entryMode.value = 'manual';
            placeId.value = '';
        }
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
    window.validateBeShipping = function () {
        if (!isActive()) return true;
        var ok = validateStreet();
        ok = validateZip() && ok;
        ok = validateCity() && ok;
        return ok;
    };

    window.getBeShippingPayload = function () {
        return {
            street_address: street.value.trim(),
            unit: unit.value.trim(),
            city: city.value.trim(),
            postal_code: zip.value.trim(),
            country: 'BE',
            place_id: placeId.value,
            entry_mode: entryMode.value
        };
    };

    // Label/email block, e.g. "Kerkstraat 12\nbus 3\n2000 Antwerpen\nBELGIË"
    window.formatBeAddress = function () {
        var p = window.getBeShippingPayload();
        var lines = [p.street_address];
        if (p.unit) lines.push(p.unit);
        lines.push((p.postal_code + ' ' + p.city).trim());
        lines.push('BELGIË');
        return lines.join('\n');
    };

    // Picked up by form_obj.validateForm() in src/common/js/integrated.js on submit.
    window.validateShippingForm = window.validateBeShipping;
})();
</script>
<?php $collector_sh->saveTranslation(); ?>
