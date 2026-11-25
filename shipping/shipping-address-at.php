<?php
if (!isset($OfferApi)) { include_once("../../integrated/setup.php"); }
include_once(BASEPATH . '/src/JsonTranslateCollector.php');

$collector_sh = new JsonCollector(
  targetLanguage: $OfferApi->targetLanguage,
  pageName: "checkout-shipping"
);

$country="at";
?>
<style>
#at-shipping-form .at-optional { color: #6b6b6b; font-weight: normal; }
#at-shipping-form .at-zip-city-row { margin-left: -6px; margin-right: -6px; }
#at-shipping-form .at-zip-city-row > [class*="col-"] { padding-left: 6px; padding-right: 6px; }
#at-shipping-form .at-house-hint { color: #b45309; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 4px; font-size: 0.85em; padding: 6px 8px; margin-top: 6px; }
</style>
<?php if($OfferApi->targetLanguage=="zh-hant" || $OfferApi->targetLanguage=="zh-hans"){ ?>
            <div class="tw-mb-2 tw-flex tw-gap-1 tw-text-[#4D4D4D]" style="font-size:0.75em; padding: 7px;border: 1px solid #f6ca79;background: #fef6e9;line-height: 1.3;" >
                <span aria-hidden="true" style="flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;width:1.3em;height:1.3em;border-radius:3px;background:#2f7cf6;color:#fff;font-family:Georgia,'Times New Roman',serif;font-weight:bold;font-style:normal;font-size:1em;line-height:1;">i</span><span><?= $collector_sh->translate("type_english_at", "Please fill in the following shipping information in German.") ?></span>
            </div>
<?php } ?>

<div id="at-shipping-form">
    <!-- Straße und Hausnummer - Google Places Autocomplete binds to #fields_address1
         (src/common/js/address.google.autocomplete.js). Works as a plain input if Places doesn't load. -->
    <div class="mb-3">
        <label class="p cart-input-label" for="fields_address1"><?= $collector_sh->translate("street_house_no_".$country, "Street and house number") ?></label>
        <input id="fields_address1" name="address 1" class="cart-input p" value="" type="text" autocomplete="off" placeholder="<?= $collector_sh->translate("p_street_house_no_".$country, "e.g. Mariahilfer Straße 12") ?>" required="required">
        <!-- Shown when the picked Places result has no street_number (customer picked a bare street) -->
        <div id="at_house_hint" class="p at-house-hint" style="display:none;"><?= $collector_sh->translate("house_number_hint_".$country, "Please add the house number. e.g. Mariahilfer Straße 12") ?></div>
    </div>

    <!-- Stiege / Stock / Tür -> shipAddress2 -->
    <div class="mb-3">
        <label class="p cart-input-label" for="fields_address2"><?= $collector_sh->translate("unit_".$country, "Staircase / floor / door") ?> <span class="at-optional"><?= $collector_sh->translate("optional_".$country, "(optional)") ?></span></label>
        <input id="fields_address2" name="address 2" class="cart-input p" value="" type="text" optional placeholder="<?= $collector_sh->translate("p_unit_".$country, "e.g. Stiege 2, 3. Stock, Tür 14") ?>">
    </div>

    <!-- PLZ (1/3) + Ort (2/3) on one row -->
    <div class="row align-items-start at-zip-city-row">
        <div class="col-4">
            <div class="mb-3">
                <label class="p cart-input-label" for="fields_zip"><?= $collector_sh->translate("postal_code_".$country, "Postal code") ?></label>
                <input id="fields_zip" name="zip" class="cart-input p" value="" type="text" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" autocomplete="postal-code" placeholder="<?= $collector_sh->translate("p_postal_code_".$country, "e.g. 1070") ?>" required="required">
            </div>
        </div>
        <div class="col-8">
            <div class="mb-3">
                <label class="p cart-input-label" for="fields_city"><?= $collector_sh->translate("town_city_".$country, "Town / city") ?></label>
                <input id="fields_city" name="city" class="cart-input p" value="" type="text" autocomplete="address-level2" placeholder="<?= $collector_sh->translate("p_town_city_".$country, "e.g. Wien") ?>" required="required">
            </div>
        </div>
    </div>

    <!-- Austrian addresses have no state line - shipState is always empty. The hidden, optional
         #fields_state stays only because the shared checkout JS expects it. -->
    <div class="mb-3 d-none">
        <select id="fields_state" name="state" class="cart-input p" optional>
            <option value=""></option>
        </select>
    </div>
    <input type="hidden" id="at_place_id" value="">
    <input type="hidden" id="at_entry_mode" value="manual">
</div>

<script>
(function () {
    var form = document.getElementById('at-shipping-form');
    var street = document.getElementById('fields_address1');
    var unit = document.getElementById('fields_address2');
    var zip = document.getElementById('fields_zip');
    var city = document.getElementById('fields_city');
    var state = document.getElementById('fields_state');
    var placeId = document.getElementById('at_place_id');
    var entryMode = document.getElementById('at_entry_mode');
    var houseHint = document.getElementById('at_house_hint');

    // Street text Places returned when the pick had NO street_number - '' otherwise. Submit is
    // blocked while the street still equals it (covers street names that contain digits, e.g.
    // "Straße des 1. Mai", which would otherwise pass the "must contain a digit" check).
    var bareStreet = '';

    // Validation messages come from src/system/<lang>.js; English fallback for languages that
    // haven't been run through src/systemLangTranslator.php yet.
    var FALLBACK = {
        invalid_street_at: 'Enter the street and house number.',
        invalid_house_number_at: 'Please add the house number.',
        invalid_zip_at: 'Enter a 4-digit postal code.',
        invalid_city_at: 'Enter the town or city.'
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
        return n >= 1010 && n <= 9992;
    }

    function validateStreet() {
        var value = street.value.trim();
        if (value === '') return inlineError(street, false, msg('invalid_street_at'));
        var ok = /\d/.test(value) && !isBareStreet();
        return inlineError(street, ok, msg('invalid_house_number_at'));
    }

    function validateZip() {
        return inlineError(zip, isValidZip(zip.value.trim()), msg('invalid_zip_at'));
    }

    function validateCity() {
        return inlineError(city, city.value.trim() !== '', msg('invalid_city_at'));
    }

    function component(place, type) {
        var list = (place && place.address_components) || [];
        for (var i = 0; i < list.length; i++) {
            if (list[i].types && list[i].types.indexOf(type) !== -1) return list[i].long_name || '';
        }
        return '';
    }

    // Street = route + " " + street_number; PLZ = postal_code (4 digits);
    // Ort = locality, else postal_town, else administrative_area_level_2.
    function applyPlace(place) {
        var route = component(place, 'route');
        var number = component(place, 'street_number');
        var plz = digitsOnly(component(place, 'postal_code'));
        var ort = component(place, 'locality') || component(place, 'postal_town') || component(place, 'administrative_area_level_2');

        street.value = (route + (number ? ' ' + number : '')).trim();
        zip.value = plz;
        city.value = ort;
        state.value = ''; // shared autocomplete fills administrative_area_level_1 - AT ships without a state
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
    // its own fill; applyPlace() then sets the AT fields from the raw place).
    street.addEventListener('address:picked', function (e) {
        var d = e.detail || {};
        if (d.place) applyPlace(d.place);
    });

    // Programmatic fills don't fire 'input', so this is customer typing only. PLZ and Ort are kept.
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
    window.validateAtShipping = function () {
        if (!isActive()) return true;
        var ok = validateStreet();
        ok = validateZip() && ok;
        ok = validateCity() && ok;
        return ok;
    };

    window.getAtShippingPayload = function () {
        return {
            street_address: street.value.trim(),
            unit: unit.value.trim(),
            city: city.value.trim(),
            postal_code: zip.value.trim(),
            country: 'AT',
            place_id: placeId.value,
            entry_mode: entryMode.value
        };
    };

    // Label/email block, e.g. "Mariahilfer Straße 12\nStiege 2, 3. Stock, Tür 14\n1070 Wien\nÖSTERREICH"
    window.formatAtAddress = function () {
        var p = window.getAtShippingPayload();
        var lines = [p.street_address];
        if (p.unit) lines.push(p.unit);
        lines.push((p.postal_code + ' ' + p.city).trim());
        lines.push('ÖSTERREICH');
        return lines.join('\n');
    };

    // Picked up by form_obj.validateForm() in src/common/js/integrated.js on submit.
    window.validateShippingForm = window.validateAtShipping;
})();
</script>
<?php $collector_sh->saveTranslation(); ?>
