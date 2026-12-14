/* Shared Create / Edit Hotel modal used by Hotel Master and Quotation Generator. */
(function (window, $) {
    'use strict';

    if (!$) {
        return;
    }

    var bound = false;
    var hotelFormSaving = false;
    var hotelFormSaveHandler = null;
    var hotelRoomSeq = 0;
    var hotelMealSeq = 0;
    var $hotelDestWrap;
    var $hotelDestId;
    var $hotelDestInput;
    var $hotelDestMenu;
    var hotelDestinationOptions = [];
    var $hotelCityWrap;
    var $hotelCityId;
    var $hotelCityInput;
    var $hotelCityMenu;
    var hotelCitySearchUrl = 'crm/ajax/search_cities.php';
    var hotelCitySearchTimer = null;
    var hotelCityLastResults = [];
    var hotelCitySelected = null;
    var hotelCityRequestSeq = 0;
    var hotelNoticeResolve = null;

    function hideHotelDestMenu() {
        $hotelDestMenu.hide().empty();
    }

    function renderHotelDestMenu(filterText) {
        var query = (filterText || '').toLowerCase().trim();
        var filtered = hotelDestinationOptions.filter(function (dest) {
            return !query || String(dest.name || '').toLowerCase().indexOf(query) >= 0;
        });

        $hotelDestMenu.empty();

        if (filtered.length === 0) {
            $hotelDestMenu.append('<div class="hotel-dest-empty">No destinations found</div>');
        } else {
            filtered.forEach(function (dest) {
                $hotelDestMenu.append(
                    $('<button type="button" class="hotel-dest-item"></button>')
                        .attr('data-id', dest.id)
                        .text(dest.name)
                );
            });
        }

        $hotelDestMenu.show();
    }

    function selectHotelDestination(dest, opts) {
        opts = opts || {};
        var previousId = String($hotelDestId.val() || '');
        $hotelDestId.val(dest.id);
        $hotelDestInput.val(dest.name);
        hideHotelDestMenu();
        if (!opts.keepCity && previousId !== String(dest.id)) {
            resetHotelCityField();
        }
        if (!opts.keepCity) {
            hotelCityLastResults = [];
            prefetchHotelCities();
        }
    }

    function syncHotelDestInputValue() {
        var text = $.trim($hotelDestInput.val());
        if (!text) {
            $hotelDestId.val('');
            return;
        }

        var exact = hotelDestinationOptions.find(function (dest) {
            return String(dest.name || '').toLowerCase() === text.toLowerCase();
        });

        $hotelDestId.val(exact ? exact.id : '');
    }

    function resetHotelDestinationField() {
        hideHotelDestMenu();
        $hotelDestId.val('');
        $hotelDestInput.val('');
    }

    function selectDestinationByName(name) {
        if (!name) {
            return;
        }
        var dest = hotelDestinationOptions.find(function (item) {
            return item.name === name;
        });
        if (!dest) {
            var lower = String(name).toLowerCase();
            dest = hotelDestinationOptions.find(function (item) {
                return String(item.name || '').toLowerCase() === lower;
            });
        }
        if (dest) {
            selectHotelDestination(dest);
        }
    }

    function hideHotelCityMenu() {
        $hotelCityMenu.hide().empty();
    }

    function formatHotelCityLabel(city) {
        var label = city.name || '';
        if (city.state_name) {
            label += ', ' + city.state_name;
        }
        if (city.country_name) {
            label += ' (' + city.country_name + ')';
        }
        if (city.airport_code) {
            label += ' [' + city.airport_code + ']';
        }
        return label;
    }

    function uniqueHotelCities(cities) {
        var seen = {};
        var unique = [];
        (cities || []).forEach(function (city) {
            var id = parseInt(city && city.id, 10) || 0;
            var name = $.trim((city && city.name) || '');
            if (id <= 0 || !name || seen[id]) {
                return;
            }
            seen[id] = true;
            unique.push(city);
        });
        return unique;
    }

    function renderHotelCityMenu(cities) {
        hotelCityLastResults = uniqueHotelCities(cities);
        $hotelCityMenu.empty();

        if (!hotelCityLastResults.length) {
            $hotelCityMenu.append('<div class="hotel-city-empty">No cities found</div>');
        } else {
            hotelCityLastResults.forEach(function (city) {
                $hotelCityMenu.append(
                    $('<button type="button" class="hotel-city-item"></button>')
                        .attr('data-id', city.id)
                        .attr('data-name', city.name)
                        .text(formatHotelCityLabel(city))
                );
            });
        }

        $hotelCityMenu.show();
    }

    function showHotelCityLoading() {
        $hotelCityMenu.html('<div class="hotel-city-empty"><i class="fas fa-spinner fa-spin mr-1"></i>Searching cities...</div>').show();
    }

    function fetchHotelCityOptions(query, callback) {
        var seq = ++hotelCityRequestSeq;
        $.getJSON(hotelCitySearchUrl, {
            q: query || '',
            destination_id: $hotelDestId.val() || '',
            limit: 25
        }).done(function (res) {
            if (seq !== hotelCityRequestSeq) {
                return;
            }
            callback((res && res.success && res.data) ? res.data : []);
        }).fail(function () {
            if (seq !== hotelCityRequestSeq) {
                return;
            }
            callback([]);
        });
    }

    function loadHotelCityMenu(query, immediate) {
        window.clearTimeout(hotelCitySearchTimer);
        showHotelCityLoading();
        hotelCitySearchTimer = window.setTimeout(function () {
            fetchHotelCityOptions(query, renderHotelCityMenu);
        }, immediate ? 0 : 220);
    }

    function prefetchHotelCities() {
        if (!$hotelDestId.val()) {
            return;
        }
        fetchHotelCityOptions('', function (cities) {
            hotelCityLastResults = uniqueHotelCities(cities);
        });
    }

    function selectHotelCity(city) {
        hotelCitySelected = {
            id: city.id,
            name: city.name || '',
            state_name: city.state_name || '',
            country_name: city.country_name || ''
        };
        $hotelCityId.val(city.id);
        $hotelCityInput.val(city.name);
        hotelCityLastResults = [hotelCitySelected].concat(hotelCityLastResults.filter(function (item) {
            return String(item.id) !== String(city.id);
        }));
        hideHotelCityMenu();
    }

    function syncHotelCityInputValue() {
        var text = $.trim($hotelCityInput.val());
        if (!text) {
            $hotelCityId.val('');
            hotelCitySelected = null;
            return;
        }

        if (hotelCitySelected && String(hotelCitySelected.name).toLowerCase() === text.toLowerCase()) {
            $hotelCityId.val(hotelCitySelected.id);
            $hotelCityInput.val(hotelCitySelected.name);
            return;
        }

        var exact = hotelCityLastResults.find(function (city) {
            return String(city.name).toLowerCase() === text.toLowerCase();
        });

        if (exact) {
            selectHotelCity(exact);
            return;
        }

        $hotelCityId.val('');
    }

    function resolveHotelCitySelection(done) {
        syncHotelCityInputValue();
        if ($hotelCityId.val()) {
            done(true);
            return;
        }
        var text = $.trim($hotelCityInput.val());
        if (!text) {
            done(false);
            return;
        }
        fetchHotelCityOptions(text, function (cities) {
            var list = uniqueHotelCities(cities);
            var exact = list.filter(function (city) {
                return String(city.name).toLowerCase() === text.toLowerCase();
            });
            if (exact.length === 1) {
                selectHotelCity(exact[0]);
                done(true);
                return;
            }
            var aliases = {
                alleppey: 'alappuzha',
                cochin: 'kochi',
                trivandrum: 'thiruvananthapuram',
                calicut: 'kozhikode'
            };
            var aliasName = aliases[text.toLowerCase()] || '';
            var aliasMatch = aliasName ? list.filter(function (city) {
                return String(city.name).toLowerCase() === aliasName;
            }) : [];
            if (aliasMatch.length === 1) {
                selectHotelCity(aliasMatch[0]);
                done(true);
                return;
            }
            done(false);
        });
    }

    function resetHotelCityField() {
        hideHotelCityMenu();
        hotelCityLastResults = [];
        hotelCitySelected = null;
        $hotelCityId.val('');
        $hotelCityInput.val('');
    }

    function refreshHotelRoomTypesVisibility() {
        var has = $('#hotelRoomTypesList').children().length > 0;
        $('#hotelRoomTypesEmpty').toggle(!has);
    }

    function refreshHotelMealPlansVisibility() {
        var has = $('#hotelMealPlansList').children().length > 0;
        $('#hotelMealPlansEmpty').toggle(!has);
    }

    function addHotelRoomTypeRow(data) {
        data = data || {};
        var idx = hotelRoomSeq++;
        var $block = $('<div class="hotel-line-item" data-room-index="' + idx + '"></div>');
        var $type = $('<input type="text" class="form-control" id="hotel_room_' + idx + '_type" name="room_types[' + idx + '][type]" placeholder="Enter room type (e.g. Standard, Deluxe, Suite)">').val(data.type || '');
        var $desc = $('<textarea class="form-control" id="hotel_room_' + idx + '_desc" name="room_types[' + idx + '][description]" rows="2" placeholder="Enter room description"></textarea>').val(data.description || '');
        var priceVal = (data.price !== undefined && data.price !== null && data.price !== '') ? data.price : '';
        var $price = $('<input type="number" class="form-control" id="hotel_room_' + idx + '_price" name="room_types[' + idx + '][price]" min="0" step="0.01" placeholder="Enter price">').val(priceVal);
        $block.append(
            '<button type="button" class="btn btn-link hotel-line-remove text-muted" aria-label="Remove room type" title="Remove">' +
                '<i class="fas fa-times"></i>' +
            '</button>'
        );
        $block.append($('<div class="form-group"></div>').append('<label for="hotel_room_' + idx + '_type">Room Type</label>').append($type));
        $block.append($('<div class="form-group"></div>').append('<label for="hotel_room_' + idx + '_desc">Description</label>').append($desc));
        $block.append(
            $('<div class="form-group mb-0"></div>')
                .append('<label for="hotel_room_' + idx + '_price">Price</label>')
                .append(
                    $('<div class="input-group"></div>')
                        .append('<div class="input-group-prepend"><span class="input-group-text">$</span></div>')
                        .append($price)
                )
        );
        $('#hotelRoomTypesList').append($block);
        refreshHotelRoomTypesVisibility();
    }

    function addHotelMealPlanRow(data) {
        data = data || {};
        var idx = hotelMealSeq++;
        var $block = $('<div class="hotel-line-item" data-meal-index="' + idx + '"></div>');
        var $name = $('<input type="text" class="form-control" id="hotel_meal_' + idx + '_name" name="meal_plans[' + idx + '][name]" placeholder="Enter meal plan (e.g. Breakfast, Half Board, All Inclusive)">').val(data.name || '');
        var $desc = $('<textarea class="form-control" id="hotel_meal_' + idx + '_desc" name="meal_plans[' + idx + '][description]" rows="2" placeholder="Enter meal plan description"></textarea>').val(data.description || '');
        var priceVal = (data.price !== undefined && data.price !== null && data.price !== '') ? data.price : '';
        var $price = $('<input type="number" class="form-control" id="hotel_meal_' + idx + '_price" name="meal_plans[' + idx + '][price]" min="0" step="0.01" placeholder="Enter price">').val(priceVal);
        $block.append(
            '<button type="button" class="btn btn-link hotel-line-remove text-muted" aria-label="Remove meal plan" title="Remove">' +
                '<i class="fas fa-times"></i>' +
            '</button>'
        );
        $block.append($('<div class="form-group"></div>').append('<label for="hotel_meal_' + idx + '_name">Meal Plan</label>').append($name));
        $block.append($('<div class="form-group"></div>').append('<label for="hotel_meal_' + idx + '_desc">Description</label>').append($desc));
        $block.append(
            $('<div class="form-group mb-0"></div>')
                .append('<label for="hotel_meal_' + idx + '_price">Price</label>')
                .append(
                    $('<div class="input-group"></div>')
                        .append('<div class="input-group-prepend"><span class="input-group-text">$</span></div>')
                        .append($price)
                )
        );
        $('#hotelMealPlansList').append($block);
        refreshHotelMealPlansVisibility();
    }

    function setHotelFormMode(mode) {
        var isEdit = mode === 'edit';
        $('#hotelFormModal').toggleClass('is-edit-mode', isEdit);
        $('#hotelFormModalLabel span').text(isEdit ? 'Edit Hotel' : 'Create Hotel');
        $('#hotelFormSubmitText').text(isEdit ? 'Update Hotel' : 'Create Hotel');
    }

    function setHotelCurrentImage(path) {
        var $wrap = $('#hotelFormCurrentImageWrap');
        var $img = $('#hotelFormCurrentImage');
        if (path) {
            $img.attr('src', path);
            $wrap.addClass('is-visible');
        } else {
            $img.attr('src', '');
            $wrap.removeClass('is-visible');
        }
    }

    function resetHotelForm() {
        var f = document.getElementById('hotelFormInner');
        if (f) {
            f.reset();
        }
        $('#hotelFormId').val('');
        resetHotelDestinationField();
        resetHotelCityField();
        $('#hotelFormStarCat').prop('selectedIndex', 0);
        $('#hotelFormStarRating').val('0');
        setHotelFormMode('create');
        setHotelCurrentImage('');
        $('#hotelFormImage').siblings('.custom-file-label').removeClass('selected').html('Choose file');
        $('#hotelRoomTypesList').empty();
        $('#hotelMealPlansList').empty();
        hotelRoomSeq = 0;
        hotelMealSeq = 0;
        refreshHotelRoomTypesVisibility();
        refreshHotelMealPlansVisibility();
    }

    function populateHotelForm(hotel) {
        if (!hotel) {
            return;
        }
        resetHotelForm();
        setHotelFormMode('edit');
        $('#hotelFormId').val(hotel.id || '');

        if (hotel.destination_id) {
            selectHotelDestination({
                id: hotel.destination_id,
                name: hotel.destination_name || ''
            }, { keepCity: true });
        }
        if (hotel.city_id) {
            selectHotelCity({
                id: hotel.city_id,
                name: hotel.city_name || ''
            });
        }

        $('#hotelFormName').val(hotel.hotel_name || '');
        $('#hotelFormDefault').prop('checked', parseInt(hotel.is_default, 10) === 1);
        if (hotel.star_category) {
            $('#hotelFormStarCat').val(hotel.star_category);
        }
        $('#hotelFormStarRating').val(hotel.star_rating != null ? hotel.star_rating : '0');
        $('#hotelFormReviewLink').val(hotel.review_link || '');
        $('#hotelFormAddress').val(hotel.address || '');
        setHotelCurrentImage(hotel.image_path || '');

        (hotel.room_types || []).forEach(function (room) {
            addHotelRoomTypeRow(room);
        });
        (hotel.meal_plans || []).forEach(function (meal) {
            addHotelMealPlanRow(meal);
        });
    }

    function applyCreatePrefill(prefill) {
        prefill = prefill || {};
        var destId = parseInt(prefill.destinationId, 10) || 0;
        var destName = $.trim(prefill.destinationName || '');
        if (destId > 0) {
            selectHotelDestination({ id: destId, name: destName }, { keepCity: true });
        } else if (destName) {
            selectDestinationByName(destName);
        }

        var cityId = parseInt(prefill.cityId, 10) || 0;
        var cityName = $.trim(prefill.cityName || '');
        if (cityId > 0) {
            selectHotelCity({ id: cityId, name: cityName });
        } else if (cityName) {
            $hotelCityInput.val(cityName);
            resolveHotelCitySelection(function () {});
        }
        prefetchHotelCities();

        if (prefill.hotelName) {
            $('#hotelFormName').val($.trim(prefill.hotelName));
        }

        var star = $.trim(prefill.starCategory || '');
        if (star && $('#hotelFormStarCat option').filter(function () { return this.value === star; }).length) {
            $('#hotelFormStarCat').val(star);
        }

        if (prefill.roomType || prefill.rate) {
            addHotelRoomTypeRow({
                type: prefill.roomType || '',
                description: '',
                price: prefill.rate || ''
            });
        }
        if (prefill.mealPlan) {
            addHotelMealPlanRow({
                name: prefill.mealPlan,
                description: '',
                price: ''
            });
        }
    }

    function hotelFormNotice(options) {
        options = options || {};
        var $modal = $('#hotelFormNoticeModal');
        if (!$modal.length) {
            return Promise.resolve(false);
        }
        var variant = String(options.variant || 'warning').toLowerCase();
        if (variant === 'danger') {
            variant = 'error';
        }
        var icon = options.icon || (variant === 'success' ? 'fas fa-check-circle' : (variant === 'error' ? 'fas fa-times-circle' : 'fas fa-exclamation-triangle'));
        $modal.removeClass('is-error is-success is-warning').addClass(variant === 'success' ? 'is-success' : (variant === 'error' ? 'is-error' : 'is-warning'));
        $('#hotelFormNoticeIcon').html('<i class="' + icon + '"></i>');
        $('#hotelFormNoticeTitle').text(options.title || (variant === 'success' ? 'Saved' : (variant === 'error' ? 'Could not continue' : 'Check the form')));
        $('#hotelFormNoticeMessage').text(options.message || '');
        $('#hotelFormNoticeOk').text(options.confirmText || 'OK');
        if (options.hideCancel) {
            $('#hotelFormNoticeCancel').hide();
        } else {
            $('#hotelFormNoticeCancel').show().text(options.cancelText || 'Cancel');
        }
        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        return new Promise(function (resolve) {
            hotelNoticeResolve = resolve;
            $modal.addClass('is-open').attr('aria-hidden', 'false');
            $('#hotelFormNoticeOk').trigger('focus');
        });
    }

    function hotelFormAlert(message, variant, title) {
        return hotelFormNotice({
            message: message,
            variant: variant || 'warning',
            title: title || '',
            hideCancel: true,
            confirmText: 'OK'
        });
    }

    function showHotelFormModal() {
        var $modal = $('#hotelFormModal');
        if (!$modal.length) {
            return;
        }
        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        $modal.off('shown.bs.modal.crmHotelForm').on('shown.bs.modal.crmHotelForm', function () {
            $('.modal-backdrop').last().addClass('hotel-form-backdrop').css('z-index', 1990);
            $('#hotelFormName').trigger('focus');
        });
        $modal.modal('show');
    }

    function openHotelFormModal(destinationName, prefill, onSaved) {
        init();
        if (typeof prefill === 'function') {
            onSaved = prefill;
            prefill = null;
        }
        hotelFormSaveHandler = typeof onSaved === 'function' ? onSaved : null;
        resetHotelForm();
        if (prefill) {
            applyCreatePrefill(prefill);
        } else if (destinationName) {
            selectDestinationByName(destinationName);
        }
        showHotelFormModal();
    }

    function openHotelEditModal(hotelId, onLoaded) {
        init();
        hotelId = parseInt(hotelId, 10) || 0;
        if (hotelId <= 0) {
            return;
        }
        hotelFormSaveHandler = null;
        $.getJSON('crm/ajax/get_hotel.php', { id: hotelId })
            .done(function (res) {
                if (!res || !res.success || !res.hotel) {
                    hotelFormAlert((res && res.message) ? res.message : 'Could not load hotel.', 'error', 'Could not load hotel');
                    return;
                }
                populateHotelForm(res.hotel);
                if (typeof onLoaded === 'function') {
                    onLoaded(res.hotel);
                }
                showHotelFormModal();
            })
            .fail(function () {
                hotelFormAlert('Could not load hotel. Please try again.', 'error', 'Could not load hotel');
            });
    }

    function deleteHotelById(hotelId, hotelName) {
        hotelId = parseInt(hotelId, 10) || 0;
        if (hotelId <= 0) {
            return;
        }
        var label = hotelName ? ('"' + hotelName + '"') : 'this hotel';
        hotelFormNotice({
            title: 'Delete hotel?',
            message: 'Delete ' + label + '? This cannot be undone from the list.',
            variant: 'error',
            confirmText: 'Delete',
            cancelText: 'Cancel',
            icon: 'fas fa-trash-alt'
        }).then(function (ok) {
            if (!ok) {
                return;
            }
            deleteHotelConfirmed(hotelId);
        });
    }

    function deleteHotelConfirmed(hotelId) {
        $.ajax({
            url: 'crm/ajax/delete_hotel.php',
            type: 'POST',
            dataType: 'json',
            data: { id: hotelId }
        }).done(function (res) {
            if (res && res.success) {
                $('#hotelFormModal').modal('hide');
                $('#hotelCityHotelsModal').modal('hide');
                $('#hotelDetailModal').modal('hide');
                window.location.reload();
                return;
            }
            hotelFormAlert((res && res.message) ? res.message : 'Could not delete hotel.', 'error', 'Could not delete hotel');
        }).fail(function () {
            hotelFormAlert('Could not delete hotel. Please try again.', 'error', 'Could not delete hotel');
        });
    }

    function bindHotelForm() {
        if (bound || !$('#hotelFormModal').length) {
            return;
        }
        bound = true;

        $hotelDestWrap = $('.js-hotel-dest-combobox');
        $hotelDestId = $('#hotelFormDestinationId');
        $hotelDestInput = $('#hotelFormDestinationInput');
        $hotelDestMenu = $('.js-hotel-dest-menu');
        $hotelCityWrap = $('.js-hotel-city-combobox');
        $hotelCityId = $('#hotelFormCityId');
        $hotelCityInput = $('#hotelFormCityInput');
        $hotelCityMenu = $('.js-hotel-city-menu');

        try {
            hotelDestinationOptions = JSON.parse($('#hotelFormInner').attr('data-hotel-destinations') || '[]');
        } catch (e) {
            hotelDestinationOptions = [];
        }

        if ($hotelDestWrap.length) {
            $hotelDestInput.on('focus click', function () {
                renderHotelDestMenu($hotelDestInput.val());
            }).on('input', function () {
                $hotelDestId.val('');
                renderHotelDestMenu($hotelDestInput.val());
            }).on('blur', function () {
                window.setTimeout(function () {
                    hideHotelDestMenu();
                    syncHotelDestInputValue();
                }, 150);
            });

            $hotelDestMenu.on('mousedown', '.hotel-dest-item', function (e) {
                e.preventDefault();
                var id = $(this).data('id');
                var dest = hotelDestinationOptions.find(function (item) {
                    return String(item.id) === String(id);
                });
                if (dest) {
                    selectHotelDestination(dest);
                }
            });
        }

        if ($hotelCityWrap.length) {
            $hotelCityInput.on('focus click', function () {
                var typed = $.trim($hotelCityInput.val());
                var selectedName = hotelCitySelected ? $.trim(hotelCitySelected.name) : '';
                loadHotelCityMenu(typed && typed !== selectedName ? typed : '', true);
            }).on('input', function () {
                $hotelCityId.val('');
                hotelCitySelected = null;
                loadHotelCityMenu($hotelCityInput.val(), false);
            }).on('blur', function () {
                window.setTimeout(function () {
                    hideHotelCityMenu();
                    syncHotelCityInputValue();
                }, 150);
            });

            $hotelCityMenu.on('mousedown', '.hotel-city-item', function (e) {
                e.preventDefault();
                var id = $(this).data('id');
                var city = hotelCityLastResults.find(function (item) {
                    return String(item.id) === String(id);
                });
                if (city) {
                    selectHotelCity(city);
                }
            });
        }

        $('#hotelFormModal').on('click', function (e) {
            if ($hotelDestWrap.length && !$hotelDestWrap.is(e.target) && $hotelDestWrap.has(e.target).length === 0) {
                hideHotelDestMenu();
            }
            if ($hotelCityWrap.length && !$hotelCityWrap.is(e.target) && $hotelCityWrap.has(e.target).length === 0) {
                hideHotelCityMenu();
            }
        });

        $('#hotelFormDeleteBtn').on('click', function () {
            var id = parseInt($('#hotelFormId').val(), 10) || 0;
            var name = $.trim($('#hotelFormName').val());
            deleteHotelById(id, name);
        });

        $('#hotelFormInner').on('submit', function (e) {
            e.preventDefault();
            if (hotelFormSaving) {
                return false;
            }
            var form = this;
            syncHotelDestInputValue();
            if (!$hotelDestId.val()) {
                hotelFormAlert('Please select a valid destination from the list.', 'warning', 'Destination required');
                $hotelDestInput.focus();
                return false;
            }
            if (!$.trim($('#hotelFormName').val())) {
                hotelFormAlert('Hotel name is required.', 'warning', 'Hotel name required');
                $('#hotelFormName').focus();
                return false;
            }

            resolveHotelCitySelection(function (cityOk) {
            if (!cityOk || !$hotelCityId.val()) {
                hotelFormAlert('Please select a valid city from the list.', 'warning', 'City required');
                $hotelCityInput.focus();
                return;
            }

            var fd = new FormData(form);
            fd.set('default_hotel', $('#hotelFormDefault').is(':checked') ? '1' : '0');

            var $btn = $('#hotelFormSubmitBtn');
            var btnHtml = $btn.html();
            hotelFormSaving = true;
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-2"></i>Saving...');

            $.ajax({
                url: 'crm/ajax/save_hotel.php',
                type: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                dataType: 'json'
            }).done(function (res) {
                if (res && res.success) {
                    var handler = hotelFormSaveHandler;
                    hotelFormSaveHandler = null;
                    if (typeof handler === 'function') {
                        handler(res, {
                            hotelName: $.trim($('#hotelFormName').val()),
                            cityId: parseInt($hotelCityId.val(), 10) || 0,
                            cityName: $.trim($hotelCityInput.val()),
                            destinationId: parseInt($hotelDestId.val(), 10) || 0,
                            starCategory: $.trim($('#hotelFormStarCat').val())
                        });
                        return;
                    }
                    $('#hotelFormModal').modal('hide');
                    window.location.reload();
                    return;
                }
			if (typeof hotelFormSaveHandler === 'function' && res && res.existing_id) {
				hotelFormSaveHandler(res, {
					hotelName: $.trim($('#hotelFormName').val()),
					cityId: parseInt($hotelCityId.val(), 10) || 0,
					cityName: $.trim($hotelCityInput.val()),
					destinationId: parseInt($hotelDestId.val(), 10) || 0,
					starCategory: $.trim($('#hotelFormStarCat').val())
				});
				return;
			}
			hotelFormAlert((res && res.message) ? res.message : 'Could not save hotel.', 'error', 'Could not save hotel');
            }).fail(function () {
                hotelFormAlert('Could not save hotel. Please try again.', 'error', 'Could not save hotel');
            }).always(function () {
                hotelFormSaving = false;
                $btn.prop('disabled', false).html(btnHtml);
            });
            });

            return false;
        });

        function closeHotelFormNotice(result) {
            $('#hotelFormNoticeModal').removeClass('is-open').attr('aria-hidden', 'true');
            if (typeof hotelNoticeResolve === 'function') {
                var resolve = hotelNoticeResolve;
                hotelNoticeResolve = null;
                resolve(!!result);
            }
        }
        $('#hotelFormNoticeOk').on('click', function () {
            closeHotelFormNotice(true);
        });
        $('#hotelFormNoticeCancel').on('click', function () {
            closeHotelFormNotice(false);
        });

        $('#hotelFormImage').on('change', function () {
            var fileName = $(this).val().split('\\').pop();
            $(this).siblings('.custom-file-label').addClass('selected').html(fileName || 'Choose file');
        });

        $('#btnAddRoomType').on('click', function () {
            addHotelRoomTypeRow();
        });

        $('#btnAddMealPlan').on('click', function () {
            addHotelMealPlanRow();
        });

        $(document).on('click.crmHotelForm', '#hotelRoomTypesList .hotel-line-remove', function () {
            $(this).closest('.hotel-line-item').remove();
            refreshHotelRoomTypesVisibility();
        });

        $(document).on('click.crmHotelForm', '#hotelMealPlansList .hotel-line-remove', function () {
            $(this).closest('.hotel-line-item').remove();
            refreshHotelMealPlansVisibility();
        });
    }

    function init() {
        if (!$('#hotelFormModal').length) {
            return;
        }
        if ($('#hotelFormModal').data('crmHotelFormReady')) {
            return;
        }
        bindHotelForm();
        $('#hotelFormModal').data('crmHotelFormReady', true);
    }

    window.CrmHotelForm = {
        init: init,
        openCreate: function (prefill, onSaved) {
            openHotelFormModal(null, prefill || {}, onSaved);
        },
        openCreateForDestination: function (destinationName) {
            openHotelFormModal(destinationName || null);
        },
        openEdit: openHotelEditModal,
        deleteById: deleteHotelById,
        hide: function () {
            $('#hotelFormModal').modal('hide');
        }
    };

    $(function () {
        init();
    });
})(window, window.jQuery);
