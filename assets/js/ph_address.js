/**
 * Philippine Address Selector — Shopee-style cascading dropdowns
 * Region → Province → City/Municipality → Barangay → Street/Unit
 *
 * Usage:
 *   PhAddress.init({
 *     container: '#addressContainer',   // where to render dropdowns
 *     hiddenInput: '#cAddress',         // hidden input that receives full address string
 *     ajaxBase: '../ajax/location.php', // path to location ajax handler
 *     value: 'Barangay, City, Province, Region' // optional: pre-fill on edit
 *   });
 *   PhAddress.getValue() → returns combined address string
 *   PhAddress.reset()    → clears all fields
 */

var PhAddress = (function () {
    var _cfg = {};

    var LABELS = {
        region:   'Region',
        province: 'Province',
        city:     'City / Municipality',
        barangay: 'Barangay',
        street:   'Street / House No. / Unit (Optional)'
    };

    function _fetch(type, code, cb) {
        var url = _cfg.ajaxBase + '?type=' + type + (code ? '&code=' + encodeURIComponent(code) : '');
        fetch(url)
            .then(function (r) { return r.json(); })
            .then(cb)
            .catch(function () { cb([]); });
    }

    function _makeRow(id, label) {
        return '<div class="col-md-6 ph-addr-row" id="row-' + id + '">' +
               '<label class="form-label">' + label + '</label>' +
               '<select class="form-select ph-addr-select" id="ph-' + id + '" disabled>' +
               '<option value="">— Select ' + label + ' —</option>' +
               '</select></div>';
    }

    function _makeStreetRow() {
        return '<div class="col-12 ph-addr-row" id="row-street">' +
               '<label class="form-label">' + LABELS.street + '</label>' +
               '<input type="text" class="form-control" id="ph-street" placeholder="E.G. 123 RIZAL ST., POBLACION" style="text-transform:uppercase">' +
               '</div>';
    }

    function _populate(selectId, items, nameKey) {
        var sel = document.getElementById(selectId);
        if (!sel) return;
        sel.innerHTML = '<option value="">— Select —</option>';
        items.forEach(function (item) {
            var opt = document.createElement('option');
            opt.value = item.code;
            opt.textContent = _titleCase(item[nameKey]);
            sel.appendChild(opt);
        });
        sel.disabled = items.length === 0;
    }

    function _clearAndDisable(ids) {
        ids.forEach(function (id) {
            var sel = document.getElementById('ph-' + id);
            if (sel) {
                if (sel.tagName === 'SELECT') {
                    sel.innerHTML = '<option value="">— Select —</option>';
                    sel.disabled = true;
                } else {
                    sel.value = '';
                }
            }
        });
    }

    function _titleCase(str) {
        if (!str) return str;
        return str.toUpperCase();
    }

    function _updateHidden() {
        if (!_cfg.hiddenInput) return;
        var parts = [];
        var street   = (document.getElementById('ph-street')   || {}).value || '';
        var barangay = (document.getElementById('ph-barangay') || {});
        var city     = (document.getElementById('ph-city')     || {});
        var province = (document.getElementById('ph-province') || {});
        var region   = (document.getElementById('ph-region')   || {});

        var brgyText = barangay.options ? (barangay.options[barangay.selectedIndex] || {}).text || '' : '';
        var cityText = city.options     ? (city.options[city.selectedIndex] || {}).text || '' : '';
        var provText = province.options ? (province.options[province.selectedIndex] || {}).text || '' : '';
        var regText  = region.options   ? (region.options[region.selectedIndex] || {}).text || '' : '';

        if (street)   parts.push(street.trim());
        if (brgyText && brgyText !== '— Select —') parts.push(brgyText);
        if (cityText && cityText !== '— Select —') parts.push(cityText);
        if (provText && provText !== '— Select —') parts.push(provText);
        if (regText  && regText  !== '— Select —') parts.push(regText);

        var hidden = document.querySelector(_cfg.hiddenInput);
        if (hidden) hidden.value = parts.join(', ');
    }

    function _bindEvents() {
        var regionSel   = document.getElementById('ph-region');
        var provinceSel = document.getElementById('ph-province');
        var citySel     = document.getElementById('ph-city');
        var barangaySel = document.getElementById('ph-barangay');
        var streetIn    = document.getElementById('ph-street');

        regionSel.addEventListener('change', function () {
            _clearAndDisable(['province', 'city', 'barangay', 'street']);
            if (!this.value) return;
            _fetch('provinces', this.value, function (data) {
                _populate('ph-province', data, 'name');
                _updateHidden();
            });
        });

        provinceSel.addEventListener('change', function () {
            _clearAndDisable(['city', 'barangay']);
            if (!this.value) return;
            _fetch('cities', this.value, function (data) {
                _populate('ph-city', data, 'name');
                _updateHidden();
            });
        });

        citySel.addEventListener('change', function () {
            _clearAndDisable(['barangay']);
            if (!this.value) return;
            _fetch('barangays', this.value, function (data) {
                _populate('ph-barangay', data, 'name');
                _updateHidden();
            });
        });

        barangaySel.addEventListener('change', function () {
            document.getElementById('ph-street').disabled = !this.value;
            _updateHidden();
        });

        streetIn.addEventListener('input', function () {
            var pos = this.selectionStart;
            this.value = this.value.toUpperCase();
            this.setSelectionRange(pos, pos);
            _updateHidden();
        });
    }

    function _renderHTML(container) {
        var el = typeof container === 'string' ? document.querySelector(container) : container;
        if (!el) return;
        el.innerHTML =
            '<div class="row g-3 ph-address-widget">' +
            _makeRow('region',   LABELS.region) +
            _makeRow('province', LABELS.province) +
            _makeRow('city',     LABELS.city) +
            _makeRow('barangay', LABELS.barangay) +
            _makeStreetRow() +
            '</div>';
    }

    /* ── Public API ─────────────────────────────────────── */

    function init(cfg) {
        _cfg = cfg;
        _renderHTML(cfg.container);
        _bindEvents();

        // Load regions
        _fetch('regions', '', function (data) {
            _populate('ph-region', data, 'name');

            // Pre-fill if editing
            if (cfg.value) {
                _prefill(cfg.value);
            }
        });
    }

    /** Find the <option> whose text equals `text` (case-insensitive); fall back to "contains". Returns its code or null. */
    function _matchOption(sel, text) {
        text = (text || '').trim().toUpperCase();
        if (!sel || !text) return null;
        var opts = sel.options, i;
        for (i = 0; i < opts.length; i++) {
            if (opts[i].value && opts[i].text.toUpperCase() === text) return opts[i].value;
        }
        for (i = 0; i < opts.length; i++) {
            if (opts[i].value && opts[i].text.toUpperCase().indexOf(text) !== -1) return opts[i].value;
        }
        return null;
    }

    /**
     * Pre-fill the selects from a stored address string:
     *   "street, barangay, city, province, region"   (street is optional)
     * Parts are read from the END, so a missing street doesn't shift anything.
     * Anything that can't be matched (e.g. an old free-text address) goes into the street box.
     */
    function _prefill(addressStr) {
        if (!addressStr) return;
        var parts = addressStr.split(',').map(function (s) { return s.trim(); });
        var n = parts.length;
        var streetIn = document.getElementById('ph-street');

        // `matched` = how many trailing parts were turned into dropdown selections
        function toStreet(matched) {
            if (streetIn) {
                streetIn.disabled = false;
                streetIn.value = parts.slice(0, Math.max(0, n - matched)).join(', ');
            }
            _updateHidden();
        }

        var regionSel  = document.getElementById('ph-region');
        var regionCode = _matchOption(regionSel, parts[n - 1]);
        if (!regionCode) return toStreet(0);
        regionSel.value = regionCode;

        _fetch('provinces', regionCode, function (provData) {
            _populate('ph-province', provData, 'name');
            var provinceSel = document.getElementById('ph-province');
            var provCode = _matchOption(provinceSel, parts[n - 2]);
            if (!provCode) return toStreet(1);
            provinceSel.value = provCode;

            _fetch('cities', provCode, function (cityData) {
                _populate('ph-city', cityData, 'name');
                var citySel  = document.getElementById('ph-city');
                var cityCode = _matchOption(citySel, parts[n - 3]);
                if (!cityCode) return toStreet(2);
                citySel.value = cityCode;

                _fetch('barangays', cityCode, function (brgyData) {
                    _populate('ph-barangay', brgyData, 'name');
                    var brgySel  = document.getElementById('ph-barangay');
                    var brgyCode = _matchOption(brgySel, parts[n - 4]);
                    if (brgyCode) { brgySel.value = brgyCode; toStreet(4); }
                    else          { toStreet(3); }
                });
            });
        });
    }

    function getValue() {
        var hidden = document.querySelector(_cfg.hiddenInput);
        return hidden ? hidden.value : '';
    }

    function reset() {
        _clearAndDisable(['province', 'city', 'barangay']);
        var regionSel = document.getElementById('ph-region');
        if (regionSel) regionSel.value = '';
        var streetIn = document.getElementById('ph-street');
        if (streetIn) { streetIn.value = ''; streetIn.disabled = true; }
        _updateHidden();
    }

    return { init: init, getValue: getValue, reset: reset };
})();
