/*

Script  : Contact Form
Version : 1.0
Author  : Surjith S M
URI     : http://themeforest.net/user/surjithctly

Copyright © All rights Reserved
Surjith S M / @surjithctly

*/

$(function() {

    "use strict";


   /* ================================================
   jQuery Validate - Reset Defaults
   ================================================ */

    $.validator.setDefaults({
        ignore: [],
        highlight: function(element) {
            $(element).closest('.form-group').addClass('has-error');
        },
        unhighlight: function(element) {
            $(element).closest('.form-group').removeClass('has-error');
        },
        errorElement: 'small',
        errorClass: 'help-block',
        errorPlacement: function(error, element) {
            if (element.parent('.input-group').length || element.parent('label').length || element.parent('.msg-input').length) {
                error.insertAfter(element.parent());
            } else {
                error.insertAfter(element);
            }
        }
    });

    /* 
    VALIDATE
    -------- */

    $("#contact_form").submit(function(e) {
        e.preventDefault();
    }).validate({
        rules: {
            name: "required",
            email: {
                required: true,
                email: true
            }
        },
        submitHandler: function(form) {

            $("#js-contact-btn").attr("disabled", true);

            /* 
            CHECK PAGE FOR REDIRECT (Thank you page)
            ---------------------------------------- */

            var redirect = $('#contact_form').data('redirect');
            var phpurl   = $('#contact_form').attr('action');

            var noredirect = false;
            if (redirect == 'none' || redirect == "" || redirect == null) {
                noredirect = true;
            }

            $("#js-contact-btn").attr("disabled", true).find("span").text("Sending...");
            $('#js-contact-result').empty();

            /* 
            FETCH SUCCESS / ERROR MSG FROM HTML DATA-ATTR
            --------------------------------------------- */

            var success_msg = $('#js-contact-result').data('success-msg');
            var error_msg = $('#js-contact-result').data('error-msg');

            var dataString = $(form).serialize();
            var show = function (type, msg) {
                $('#js-contact-result').html($('<div class="msg-result is-' + type + '">')
                    .append('<i class="fa ' + (type === 'ok' ? 'fa-check-circle' : 'fa-exclamation-circle') + '" aria-hidden="true"></i> ')
                    .append(document.createTextNode(msg)));
            };
            var done = function () {
                setTimeout(function () { $("#js-contact-btn").attr("disabled", false).find("span").text("Send message"); }, 800);
            };

            /* 
             AJAX POST
             --------- */

            $.ajax({
                type: "POST",
                data: dataString,
                url: phpurl,
                cache: false,
                success: function(d) {
                    $(".form-group").removeClass("has-success");
                    if (d == 'success') {
                        if (noredirect) {
                            show('ok', success_msg);
                            $('#contact_form')[0].reset();
                        } else {
                            try { sessionStorage.setItem('tw_contact_name', String($('#cf-name').val() || '').trim().split(/\s+/)[0].slice(0, 30)); } catch (e) {}
                            window.location.href = redirect;
                        }
                    } else {
                        show('err', error_msg);
                    }
                    done();
                },
                error: function(xhr) {
                    // php/contact.php explains what went wrong (invalid field, too many messages) in plain text
                    var text = xhr.responseText && xhr.responseText.length < 200 && xhr.responseText.indexOf('<') === -1 ? xhr.responseText : error_msg;
                    show('err', xhr.status ? text : 'Could not reach the server. Please check your connection.');
                    done();
                }
            });
            return false;

        }
    });

})
