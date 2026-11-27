// For example: <script
// src="https://maps.googleapis.com/maps/api/js?key=YOUR_API_KEY&libraries=places">
let autocomplete;
let address1Field;
let address2Field;
let postalField;
let fieldsCity;

// Countries (ISO codes, lowercase) where address autocomplete is enabled
const AUTOCOMPLETE_COUNTRIES = ["us", "gr", "ch", "pt", "at", "pl", "be", "fi"];

// Countries whose street address reads "name then number" (e.g. "Bahnhofstrasse 12") instead of
// this file's default "number then name" (e.g. "12 Main St") - only affects the order fillInAddress
// builds address1Field.value in, nothing else.
const STREET_NAME_FIRST_COUNTRIES = ["ch", "pt", "at", "pl", "be", "fi"];

// Separator between street name and number for STREET_NAME_FIRST_COUNTRIES (default: a space),
// e.g. PT "Rua de Santa Catarina, 123".
const STREET_NUMBER_SEPARATOR = { pt: ", " };

// Countries whose street name and district are taken in full (long_name) - Google's short_name
// abbreviates PT streets ("R. de Santa Catarina"). For these, the locality also falls back to
// postal_town, then administrative_area_level_2, then administrative_area_level_3 when empty.
const LONG_NAME_COUNTRIES = ["pt", "at", "pl", "be", "fi"];

// Use the selected country's ISO code (e.g. "US", "CA") to restrict results
function getSelectedCountry() {
  const countrySelect = document.querySelector("#fields_country_select");
  return countrySelect && countrySelect.value ? countrySelect.value.toLowerCase() : "us";
}

function isAutocompleteCountry() {
  return AUTOCOMPLETE_COUNTRIES.includes(getSelectedCountry());
}

// Restrict results to the selected country, or hide the suggestions entirely
// when the country is not supported. Only the body-level .pac-container is
// hidden so the Klarna popup's own autocomplete is not affected.
function updateCountryRestriction() {
  const enabled = isAutocompleteCountry();
  document.body.classList.toggle("address-autocomplete-off", !enabled);
  if (autocomplete && enabled) {
    autocomplete.setComponentRestrictions({ country: [getSelectedCountry()] });
  }
}

// Attach autocomplete to the current #fields_address1. The shipping fields are
// reloaded via AJAX when the country changes (dynamic shipping fields), which
// replaces the input, so re-bind whenever a new one appears.
function bindAutocomplete() {
  const input = document.querySelector("#fields_address1");
  if (!input || input === address1Field) return;

  if (autocomplete) {
    google.maps.event.clearInstanceListeners(autocomplete);
  }

  address1Field = input;
  address2Field = document.querySelector("#fields_address2");
  postalField = document.querySelector("#fields_zip");
  fieldsCity = document.querySelector("#fields_city");

  autocomplete = new google.maps.places.Autocomplete(address1Field, {
    componentRestrictions: { country: isAutocompleteCountry() ? [getSelectedCountry()] : AUTOCOMPLETE_COUNTRIES },
    fields: ["address_components", "geometry", "place_id"],
    types: ["address"]
  });
  autocomplete.addListener("place_changed", fillInAddress);
  updateCountryRestriction();
}

function initAutocomplete() {
  const style = document.createElement("style");
  style.textContent = "body.address-autocomplete-off > .pac-container { display: none !important; }";
  document.head.appendChild(style);

  bindAutocomplete();

  // Delegated so it survives the country select being re-rendered; jQuery is
  // used when present because .trigger("change") does not fire native listeners.
  if (window.jQuery) {
    window.jQuery(document).on("change", "#fields_country_select", updateCountryRestriction);
  } else {
    document.addEventListener("change", (e) => {
      if (e.target && e.target.id === "fields_country_select") updateCountryRestriction();
    });
  }

  new MutationObserver(bindAutocomplete).observe(document.body, { childList: true, subtree: true });
}

function fillInAddress() {
  if (!isAutocompleteCountry()) return;

  // Get the place details from the autocomplete object.
  const place = autocomplete.getPlace();
  if (!place || !place.address_components) return;
  let address1 = "";
  let postcode = "";
  let country ="";
  let state ="";
  let routeName = "", streetNumber = ""; // tracked separately so STREET_NAME_FIRST_COUNTRIES can reorder below
  const selectedCountry = getSelectedCountry();
  const useLongNames = LONG_NAME_COUNTRIES.includes(selectedCountry);
  let localityFallback = {};

  // Stale values from a previous pick must not survive when this result lacks them.
  if (useLongNames) {
    fieldsCity.value = "";
    postalField.value = "";
  }

  // Get each component of the address from the place details,
  // and then fill-in the corresponding field on the form.
  // place.address_components are google.maps.GeocoderAddressComponent objects
  // which are documented at http://goo.gle/3l5i5Mr
  for (let component of place.address_components) {
    // @ts-ignore remove once typings fixed
    let componentType = component.types[0];

    switch (componentType) {
      case "street_number": {
        address1 = `${component.long_name} ${address1}`;
        streetNumber = component.long_name;
        break;
      }

      case "route": {
        routeName = useLongNames ? component.long_name : component.short_name;
        address1 += routeName;
        break;
      }

      case "postal_code": {
        postcode = `${component.long_name}${postcode}`;
        break;
      }

      case "postal_code_suffix": {
        postcode = `${postcode}-${component.long_name}`;
        break;
      }
      case "locality":
        fieldsCity.value = component.long_name;
        if(component.long_name!=""){
           fieldsCity.classList.remove("error")
           const citylabel= fieldsCity.nextElementSibling;
           if (citylabel) {
                citylabel.setAttribute("style", "font-size: 0.8rem; top: 5px;");            
           }
        }
        break;
      
      case "country":
        country = component.short_name;
        
        break;
      case "administrative_area_level_1": {
        state = useLongNames ? component.long_name : component.short_name;
        break;
      }
      case "postal_town":
      case "administrative_area_level_2":
      case "administrative_area_level_3":
        localityFallback[componentType] = component.long_name;
        break;
    }
  }

  
  //country
  let select_country = document.querySelector("#fields_country_select");
  select_country.value = country;

  if(document.getElementById("shipping-container")==null){
     select_country.dispatchEvent(new Event("change", { bubbles: true }));
  }  

  //state
  var select_state = document.querySelector("#fields_state");
  select_state.classList.remove("error")    
  if (document.querySelectorAll("#fields_state option[value='"+state+"']").length > 0) {    
      select_state.value = state;
      select_state.dispatchEvent(new Event("change", { bubbles: true }));
  }else{
      var select = document.getElementById("fields_state");
      var found=false;
      for (var option of select.options) {    
          if (option.text.toLowerCase().includes(state.toLowerCase())) {
              found=true;
              option.selected = true;
              break;
          }
      }

      if(!found){
        var option = new Option(state, state, false, true);
        select_state.add(option);
      }
  }  

  if (useLongNames && fieldsCity.value === "") {
    fieldsCity.value = localityFallback.postal_town || localityFallback.administrative_area_level_2 || localityFallback.administrative_area_level_3 || "";
  }

  if (STREET_NAME_FIRST_COUNTRIES.includes(selectedCountry)) {
    const separator = STREET_NUMBER_SEPARATOR[selectedCountry] || " ";
    address1 = (routeName + (streetNumber ? separator + streetNumber : "")).trim();
  }
  address1Field.value = address1;
  if(postcode!=""){
        postalField.classList.remove("error")
        const ziplabel= postalField.nextElementSibling;
        if (ziplabel) {
            ziplabel.setAttribute("style", "font-size: 0.8rem; top: 5px;");
        }
        postalField.value = postcode;
   }

  var address_1_el=document.querySelector('#fields_address1');
  var address_1_=document.querySelector('#fields_address1 + span.error-message');
  if(address_1_ && !address_1_el.classList.contains('error')){
    address_1_.remove();
  }

  var city_el=document.querySelector('#fields_city');
  var city_=document.querySelector('#fields_city + span.error-message');
  if(city_ && !city_el.classList.contains('error')){
    city_.remove();
  }
  
  var state_el=document.querySelector('#fields_state');
  var state_=document.querySelector('#fields_state + span.error-message');
  if(state_ && !state_el.classList.contains('error')){
    state_.remove();
  }

  var zip_el=document.querySelector('#fields_zip');
  var zip_=document.querySelector('#fields_zip + span.error-message');
  if(zip_ && !zip_el.classList.contains('error')){
    zip_.remove();
  }

  // After filling the form with address components from the Autocomplete
  // prediction, set cursor focus on the second address line to encourage
  // entry of subpremise information such as apartment, unit, or floor number.
  // Some countries (e.g. FI) have no Address 2 field.
  if (address2Field) address2Field.focus();

  // Lets a country's shipping partial react to the pick (e.g. PT shows a confirmation line or
  // opens manual mode when the result has no valid postal code/locality).
  address1Field.dispatchEvent(new CustomEvent("address:picked", {
    bubbles: true,
    detail: { placeId: place.place_id || "", postcode: postcode, city: fieldsCity.value, district: state, country: country, street: routeName, streetNumber: streetNumber, address1: address1, place: place }
  }));
}

window.initAutocomplete = initAutocomplete;