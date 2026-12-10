/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

define([
    'jquery'
], function ($) {
    'use strict';

    /**
     * "Prettify JSON" on the log detail page.
     *
     * The logged bodies come from whoever called the API, so they are only ever handled as text:
     * parsed with JSON.parse, printed with JSON.stringify and written back with .text(), never as HTML.
     */
    return function (config, element) {
        $(element).on('click', '.js_beauty_json', function (event) {
            var $button = $(event.currentTarget),
                $target = $button.closest('p').next('.js_json_target'),
                pretty;

            try {
                pretty = JSON.stringify(JSON.parse($target.text()), null, 4);
            } catch (error) {
                $button.prop('disabled', true).text('Not valid JSON');

                return;
            }

            $target.text(pretty);
            $button.hide();
        });
    };
});
