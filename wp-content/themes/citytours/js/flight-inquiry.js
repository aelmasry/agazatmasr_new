/**
 * Flight inquiry form (flight-booking.php).
 *
 * Progressive enhancement: without JS the form posts to admin-post.php and the
 * server redirects back with a status; which route block shows per trip type
 * is pure CSS (:has). With JS it posts to admin-ajax.php and shows the result
 * inline, disables the inactive route block (so it is neither validated nor
 * sent), adds the Arabic datepicker, passenger steppers and add/remove legs.
 * The server remains the authority and returns per-field errors.
 */
(function ($) {
    'use strict';

    var cfg = window.agzFlightInquiry || {};
    var i18n = cfg.i18n || {};

    $(function () {
        var $form = $('#agz-flight-inquiry-form');
        if (!$form.length || !cfg.ajaxUrl) {
            return;
        }

        var $feedback = $('.agz-fi-feedback');
        var $submit = $form.find('.agz-fi-submit');
        var submitText = $submit.text();
        var $single = $form.find('.agz-fi-single');
        var $multi = $form.find('.agz-fi-multi');
        var $legs = $multi.find('.agz-fi-legs');
        var legTemplate = ($('#agz-fi-leg-template').html() || '').trim();
        var maxLegs = parseInt($multi.data('max-legs'), 10) || 5;
        var minLegs = $legs.children('.agz-fi-leg').length;
        var $travel = $form.find('[name="travel_date"]');
        var $return = $form.find('[name="return_date"]');
        var $returnCol = $form.find('.agz-fi-return');
        var today = new Date();
        today.setHours(0, 0, 0, 0);

        $form.addClass('agz-fi-js');

        // Remember static descriptions (e.g. passenger age bands) so error
        // messages can be added to them and removed again.
        $form.find('[aria-describedby]').each(function () {
            $(this).data('agzHint', this.getAttribute('aria-describedby'));
        });

        initDate($travel);
        initDate($return);
        $legs.find('.agz-fi-date').each(function () {
            initDate($(this));
        });
        // Shared range highlighting from js/date-range.js; same-day return allowed.
        if ($.fn.datepicker && window.CTDateRange) {
            window.CTDateRange.attach($travel, $return, {minNights: 0});
        }

        syncTripType();
        syncLegButtons();

        $form.on('change', '[name="trip_type"]', syncTripType);
        $form.on('input change', 'input, textarea', function () {
            clearFieldError($(this).parents('[data-field]'));
        });
        $form.on('click', '.agz-fi-step-btn', onStep);
        $form.on('click', '.agz-fi-add-leg', addLeg);
        $form.on('click', '.agz-fi-remove-leg', removeLeg);
        $legs.on('change', '.agz-fi-date', syncLegDates);
        $form.on('submit', onSubmit);

        function parseYmd(value) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
        }

        // Swap a native date input for the theme's Arabic datepicker, keeping
        // the YYYY-MM-DD value format the server expects.
        function initDate($input) {
            if (!$.fn.datepicker || !$input.length) {
                return; // Native <input type="date"> stays in place.
            }
            var el = $input[0];
            var maxDate = parseYmd(el.getAttribute('max'));
            el.type = 'text';
            el.setAttribute('pattern', '\\d{4}-\\d{2}-\\d{2}');
            el.setAttribute('inputmode', 'none'); // No virtual keyboard over the calendar.

            var options = {
                format: 'yyyy-mm-dd',
                language: 'ar',
                startDate: today,
                autoclose: true,
                todayHighlight: true
            };
            if (maxDate) {
                options.endDate = maxDate;
            }
            $input.datepicker(options);
        }

        function currentTripType() {
            return $form.find('[name="trip_type"]:checked').val() || 'one_way';
        }

        // Enable + require only the fields of the selected trip type.
        function setActive($block, active) {
            $block.find('input').prop('disabled', !active).prop('required', active);
            if (!active) {
                clearFieldError($block.find('[data-field]'));
            }
        }

        function syncTripType() {
            var type = currentTripType();
            var multi = type === 'multi_city';

            setActive($single, !multi);
            setActive($multi, multi);

            if (!multi) {
                var roundTrip = type === 'round_trip';
                setActive($returnCol, roundTrip);
                if (!roundTrip) {
                    $return.val('');
                    if ($return.data('datepicker')) {
                        $return.datepicker('update');
                    }
                }
            }
        }

        function legCount() {
            return $legs.children('.agz-fi-leg').length;
        }

        function syncLegButtons() {
            $multi.find('.agz-fi-add-leg').prop('hidden', legCount() >= maxLegs);
            $multi.find('.agz-fi-remove-leg').prop('hidden', legCount() <= minLegs);
        }

        function addLeg() {
            var count = legCount();
            if (count >= maxLegs || !legTemplate) {
                return;
            }
            var html = legTemplate.replace(/__i__/g, String(count)).replace(/__n__/g, String(count + 1));
            var $leg = $(html).appendTo($legs);

            // A new leg starts where the previous one landed, which is the usual case.
            var $prev = $leg.prev('.agz-fi-leg');
            $leg.find('[name$="[from]"]').val($prev.find('[name$="[to]"]').val() || '');

            $leg.find('input').prop('required', true);
            initDate($leg.find('.agz-fi-date'));
            syncLegDates();
            syncLegButtons();
            $leg.find('input').first().trigger('focus');
        }

        // Only the last leg can be removed, so names stay contiguous (legs[0..n]).
        function removeLeg() {
            if (legCount() <= minLegs) {
                return;
            }
            var $last = $legs.children('.agz-fi-leg').last();
            var $date = $last.find('.agz-fi-date');
            if ($date.data('datepicker')) {
                $date.datepicker('destroy');
            }
            $last.remove();
            syncLegButtons();
            $legs.children('.agz-fi-leg').last().find('input').first().trigger('focus');
        }

        // Each leg's calendar starts no earlier than the previous leg's date.
        function syncLegDates() {
            if (!$.fn.datepicker) {
                return;
            }
            var floor = today;
            $legs.find('.agz-fi-date').each(function () {
                var $input = $(this);
                if ($input.data('datepicker')) {
                    $input.datepicker('setStartDate', floor);
                }
                var picked = parseYmd($input.val());
                if (picked && picked >= floor) {
                    floor = picked;
                }
            });
        }

        function onStep() {
            var $input = $(this).closest('.agz-fi-stepper').find('input');
            var min = parseInt($input.attr('min'), 10) || 0;
            var max = parseInt($input.attr('max'), 10) || 99;
            var value = (parseInt($input.val(), 10) || 0) + parseInt($(this).data('step'), 10);
            $input.val(Math.min(max, Math.max(min, value))).trigger('change');
        }

        function onSubmit(event) {
            event.preventDefault();
            if ($submit.prop('disabled')) {
                return;
            }

            clearAllErrors();
            $feedback.empty();
            setBusy(true);

            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                data: $form.serialize(), // Disabled (inactive) fields are skipped.
                dataType: 'json'
            }).done(handleResponse).fail(function (xhr) {
                // Validation/nonce/rate-limit errors arrive as 4xx with a JSON body.
                if (xhr.responseJSON && xhr.responseJSON.data) {
                    handleResponse(xhr.responseJSON);
                } else {
                    showMessage(false, i18n.failed);
                }
            }).always(function () {
                setBusy(false);
            });
        }

        function handleResponse(res) {
            var data = (res && res.data) || {};

            if (res && res.success) {
                $form[0].reset();
                $form.prop('hidden', true);
                showMessage(true, data.message);
                return;
            }

            showMessage(false, data.message || i18n.failed);

            var $firstInvalid = null;
            $.each(data.errors || {}, function (field, message) {
                var $group = $form.find('[data-field="' + field + '"]');
                if (!$group.length) {
                    return;
                }
                var $input = $group.find('input, textarea, select').first();
                var errorId = 'agz-fi-error-' + field;

                $group.addClass('has-error');
                $('<span class="agz-fi-error"></span>').attr('id', errorId).text(message).appendTo($group);
                var hint = $input.data('agzHint');
                $input.attr({'aria-invalid': 'true', 'aria-describedby': hint ? errorId + ' ' + hint : errorId});

                if (!$firstInvalid) {
                    $firstInvalid = $input;
                }
            });

            if ($firstInvalid) {
                $firstInvalid.trigger('focus');
            }
        }

        function showMessage(success, message) {
            $('<div class="alert"></div>')
                .addClass(success ? 'alert-success' : 'alert-danger')
                .text(message || '')
                .appendTo($feedback.empty());

            if ($feedback[0].scrollIntoView) {
                $feedback[0].scrollIntoView({behavior: 'smooth', block: 'center'});
            }
            if (success) {
                $feedback.trigger('focus');
            }
        }

        function clearFieldError($group) {
            $group.removeClass('has-error').children('.agz-fi-error').remove();
            $group.find('[aria-invalid]').each(function () {
                var $input = $(this);
                $input.removeAttr('aria-invalid');
                var hint = $input.data('agzHint');
                if (hint) {
                    $input.attr('aria-describedby', hint);
                } else {
                    $input.removeAttr('aria-describedby');
                }
            });
        }

        function clearAllErrors() {
            clearFieldError($form.find('[data-field]'));
        }

        function setBusy(busy) {
            $submit.prop('disabled', busy).text(busy ? (i18n.sending || submitText) : submitText);
            $form.attr('aria-busy', busy ? 'true' : 'false');
        }
    });
})(jQuery);
