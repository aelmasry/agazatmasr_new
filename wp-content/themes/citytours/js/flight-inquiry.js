/**
 * Flight inquiry form (flight-booking.php).
 *
 * Progressive enhancement: without JS the form posts to admin-post.php and the
 * server redirects back with a status. With JS it posts to admin-ajax.php and
 * shows the result inline. Native HTML5 validation runs first; the server
 * remains the authority and returns per-field errors.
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
        var $travel = $form.find('[name="travel_date"]');
        var $return = $form.find('[name="return_date"]');
        var $returnCol = $form.find('.agz-fi-return');

        initDates();
        syncTripType();

        $form.on('change', '[name="trip_type"]', syncTripType);
        $form.on('input change', '.form-control', function () {
            clearFieldError($(this).closest('[data-field]'));
        });
        $form.on('submit', onSubmit);

        function parseYmd(value) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
            return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
        }

        // Swap the native date inputs for the theme's Arabic datepicker, keeping
        // the YYYY-MM-DD value format the server expects.
        function initDates() {
            if (!$.fn.datepicker) {
                return; // Native <input type="date"> stays in place.
            }

            var today = new Date();
            today.setHours(0, 0, 0, 0);

            $travel.add($return).each(function () {
                var maxDate = parseYmd(this.getAttribute('max'));
                this.type = 'text';
                this.setAttribute('pattern', '\\d{4}-\\d{2}-\\d{2}');
                this.setAttribute('inputmode', 'none'); // No virtual keyboard over the calendar.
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
                $(this).datepicker(options);
            });

            // Shared range highlighting from js/date-range.js; same-day return allowed.
            if (window.CTDateRange) {
                window.CTDateRange.attach($travel, $return, {minNights: 0});
            }
        }

        function syncTripType() {
            var roundTrip = $form.find('[name="trip_type"]:checked').val() === 'round_trip';

            $returnCol.prop('hidden', !roundTrip);
            $return.prop('required', roundTrip);

            if (!roundTrip) {
                $return.val('');
                if ($return.data('datepicker')) {
                    $return.datepicker('update');
                }
                clearFieldError($returnCol.find('[data-field]'));
            }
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
                data: $form.serialize(),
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
                $input.attr({'aria-invalid': 'true', 'aria-describedby': errorId});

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
            $group.removeClass('has-error').find('.agz-fi-error').remove();
            $group.find('[aria-invalid]').removeAttr('aria-invalid aria-describedby');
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
