/* global jQuery, ajaxurl, wpsSettingsTables */
(function($) {
    document.documentElement.classList.add('wps-has-js');

    function buildRedirectUrl(tableId, status) {
        var url = new URL(window.location.href);
        url.searchParams.set('wps_table', tableId);
        url.searchParams.set(status, '1');
        url.searchParams.delete('edit');
        return url.toString();
    }

    function applySort($table, colIndex, direction) {
        var $tbody = $table.find('tbody');
        var rows = $tbody.find('tr').get();

        rows.sort(function(a, b) {
            var aText = $(a).children('td,th').eq(colIndex).text().trim().toLowerCase();
            var bText = $(b).children('td,th').eq(colIndex).text().trim().toLowerCase();
            if (aText < bText) return direction === 'asc' ? -1 : 1;
            if (aText > bText) return direction === 'asc' ? 1 : -1;
            return 0;
        });

        $.each(rows, function(_, row) {
            $tbody.append(row);
        });
    }

    /**
     * Evaluate a single condition against the current form state.
     *
     * @param {Object} condition - Condition object with field, operator, value.
     * @param {jQuery} $form - The form element to check values in.
     * @return {boolean} Whether the condition is met.
     */
    function evaluateCondition(condition, $form) {
        var fieldName = condition.field;
        var operator = condition.operator;
        var targetValue = condition.value;

        var $field = $form.find('[name="' + fieldName + '"]');
        if (!$field.length) {
            return false;
        }

        var fieldValue;
        if ($field.attr('type') === 'checkbox') {
            fieldValue = $field.is(':checked') ? $field.val() : '';
        } else if ($field.attr('type') === 'radio') {
            fieldValue = $form.find('[name="' + fieldName + '"]:checked').val() || '';
        } else {
            fieldValue = $field.val() || '';
        }

        switch (operator) {
            case 'equals':
                return fieldValue === targetValue;
            case 'not_equals':
                return fieldValue !== targetValue;
            case 'in':
                if (Array.isArray(targetValue)) {
                    return targetValue.indexOf(fieldValue) !== -1;
                }
                return fieldValue === targetValue;
            case 'not_in':
                if (Array.isArray(targetValue)) {
                    return targetValue.indexOf(fieldValue) === -1;
                }
                return fieldValue !== targetValue;
            case 'empty':
                return !fieldValue || fieldValue === '';
            case 'not_empty':
                return fieldValue && fieldValue !== '';
            default:
                return true;
        }
    }

    /**
     * Evaluate all conditions for a field row.
     * All conditions must be true (AND logic).
     *
     * @param {Array} conditions - Array of condition objects.
     * @param {jQuery} $form - The form element.
     * @return {boolean} Whether all conditions are met.
     */
    function evaluateConditions(conditions, $form) {
        if (!conditions || !conditions.length) {
            return true;
        }
        for (var i = 0; i < conditions.length; i++) {
            if (!evaluateCondition(conditions[i], $form)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Apply conditional visibility to everything in the form carrying data-conditions.
     * Handles:
     * - tr[data-conditions] for WP_Settings_Table modals
     * - .wps-field-wrapper[data-conditions] for regular settings forms
     * - .wps-section-wrapper[data-conditions] for whole sections
     *
     * @param {jQuery} $form - The form element.
     */
    function applyConditionalVisibility($form) {
        // Handle tr[data-conditions] (table modals).
        $form.find('tr[data-conditions]').each(function() {
            var $row = $(this);
            var conditions;
            try {
                conditions = JSON.parse($row.attr('data-conditions'));
            } catch (e) {
                return;
            }
            if (evaluateConditions(conditions, $form)) {
                $row.show();
            } else {
                $row.hide();
            }
        });

        // Handle .wps-field-wrapper[data-conditions] (regular settings forms).
        $form.find('.wps-field-wrapper[data-conditions]').each(function() {
            var $wrapper = $(this);
            var $row = $wrapper.closest('tr');
            var conditions;
            try {
                conditions = JSON.parse($wrapper.attr('data-conditions'));
            } catch (e) {
                return;
            }
            if (evaluateConditions(conditions, $form)) {
                if ($row.length) {
                    $row.show();
                } else {
                    $wrapper.show();
                }
            } else {
                if ($row.length) {
                    $row.hide();
                } else {
                    $wrapper.hide();
                }
            }
        });

        // Handle .wps-section-wrapper[data-conditions] (whole sections). The
        // wrapper holds the heading and the form-table, so a section that does
        // not apply leaves no empty heading behind.
        $form.find('.wps-section-wrapper[data-conditions]').each(function() {
            var $section = $(this);
            var conditions;
            try {
                conditions = JSON.parse($section.attr('data-conditions'));
            } catch (e) {
                return;
            }
            if (evaluateConditions(conditions, $form)) {
                $section.show();
            } else {
                $section.hide();
            }
        });
    }

    /**
     * Get all field names that other fields depend on (controlling fields).
     *
     * @param {Object} fieldConditions - Map of field name to conditions array.
     * @return {Array} Array of unique controlling field names.
     */
    function getControllingFields(fieldConditions) {
        var controllingFields = [];
        Object.keys(fieldConditions).forEach(function(fieldName) {
            var conditions = fieldConditions[fieldName];
            conditions.forEach(function(condition) {
                if (condition.field && controllingFields.indexOf(condition.field) === -1) {
                    controllingFields.push(condition.field);
                }
            });
        });
        return controllingFields;
    }

    $('.wps-table').each(function() {
        var $container = $(this);
        var tableId = $container.data('table-id');
        var ajaxAction = $container.data('ajax-action');
        var ajaxNonce = $container.data('ajax-nonce');
        var tableData = (window.wpsSettingsTables && window.wpsSettingsTables[tableId]) ? window.wpsSettingsTables[tableId] : {};
        var rows = tableData.rows || {};

        var $modal = $container.find('.wps-modal');
        var $modalTitle = $modal.find('.wps-modal-title');
        var $modalForm = $modal.find('.wps-modal-form');

        function openModal(title, rowId) {
            $modalTitle.text(title);
            $modal.removeClass('wps-modal-hidden');
            $modal.attr('aria-hidden', 'false');
            $modalForm[0].reset();
            $modalForm.find('input[name="row_id"]').val(rowId || '');

            if (rowId && rows[rowId]) {
                var row = rows[rowId];
                Object.keys(row).forEach(function(key) {
                    // Check for checkbox first (specifically target type=checkbox to avoid hidden inputs)
                    var $checkbox = $modalForm.find('[name="' + key + '"][type="checkbox"]');
                    if ($checkbox.length) {
                        $checkbox.prop('checked', !!row[key]);
                        return;
                    }

                    // Check for radio buttons
                    var $radio = $modalForm.find('[name="' + key + '"][type="radio"]');
                    if ($radio.length) {
                        $modalForm.find('[name="' + key + '"][value="' + row[key] + '"]').prop('checked', true);
                        return;
                    }

                    // Check for field_map type
                    var $fieldMapData = $modalForm.find('[name="' + key + '"].wps-field-map-data');
                    if ($fieldMapData.length) {
                        // This is a field_map field - trigger custom event to populate rows
                        $fieldMapData.val(JSON.stringify(row[key])).trigger('wps-field-map-load');
                        return;
                    }

                    // Handle all other field types
                    var $field = $modalForm.find('[name="' + key + '"]');
                    if ($field.length) {
                        $field.val(row[key]);
                    }
                });
            }

            // Apply conditional visibility after form is populated.
            applyConditionalVisibility($modalForm);
        }

        function closeModal() {
            $modal.addClass('wps-modal-hidden');
            $modal.attr('aria-hidden', 'true');
        }

        // Set up conditional visibility listeners for controlling fields.
        var fieldConditions = tableData.field_conditions || {};
        var controllingFields = getControllingFields(fieldConditions);
        if (controllingFields.length) {
            controllingFields.forEach(function(fieldName) {
                $modalForm.on('change', '[name="' + fieldName + '"]', function() {
                    applyConditionalVisibility($modalForm);
                });
            });

            // Also apply to fallback form if it exists.
            var $fallbackForm = $container.find('.wps-fallback-form form');
            if ($fallbackForm.length) {
                controllingFields.forEach(function(fieldName) {
                    $fallbackForm.on('change', '[name="' + fieldName + '"]', function() {
                        applyConditionalVisibility($fallbackForm);
                    });
                });
                // Apply initial visibility on page load for fallback form.
                applyConditionalVisibility($fallbackForm);
            }
        }

        $container.on('click', '.wps-add-row', function() {
            openModal('Add Item', '');
        });

        $container.on('click', '.wps-edit-row', function(e) {
            e.preventDefault();
            var rowId = $(this).data('row-id');
            openModal('Edit Item', rowId);
        });

        $container.on('click', '.wps-delete-row', function() {
            var rowId = $(this).data('row-id');
            if (!rowId || !confirm('Are you sure you want to delete this item?')) {
                return;
            }
            $.post(ajaxurl, {
                action: ajaxAction,
                nonce: ajaxNonce,
                subaction: 'delete',
                row_id: rowId
            }).done(function(response) {
                if (response.success) {
                    window.location.href = buildRedirectUrl(tableId, 'deleted');
                } else {
                    alert(response.data && response.data.message ? response.data.message : 'Error deleting item.');
                }
            });
        });

        $container.on('click', '.wps-toggle-status', function() {
            var $button = $(this);
            var rowId = $button.data('row-id');
            var targetStatus = $button.data('target-status');
            if (!rowId) return;

            $.post(ajaxurl, {
                action: ajaxAction,
                nonce: ajaxNonce,
                subaction: 'toggle_status',
                row_id: rowId,
                target_status: targetStatus
            }).done(function(response) {
                if (response.success) {
                    window.location.reload();
                } else {
                    alert(response.data && response.data.message ? response.data.message : 'Error toggling status.');
                }
            });
        });

        $container.on('click', '.wps-status-toggle', function() {
            var rowId = $(this).data('row-id');
            if (!rowId) return;
            $.post(ajaxurl, {
                action: ajaxAction,
                nonce: ajaxNonce,
                subaction: 'toggle',
                row_id: rowId
            }).done(function(response) {
                if (response.success) {
                    window.location.href = buildRedirectUrl(tableId, 'saved');
                } else {
                    alert(response.data && response.data.message ? response.data.message : 'Error updating status.');
                }
            });
        });

        $modal.on('click', '.wps-modal-close, .wps-modal-cancel', function() {
            closeModal();
        });

        $modal.on('click', function(e) {
            if ($(e.target).is('.wps-modal')) {
                closeModal();
            }
        });

        $modalForm.on('submit', function(e) {
            e.preventDefault();
            var data = $modalForm.serializeArray();
            var payload = {
                action: ajaxAction,
                nonce: ajaxNonce,
                subaction: 'save'
            };
            data.forEach(function(item) {
                payload[item.name] = item.value;
            });

            $.post(ajaxurl, payload).done(function(response) {
                if (response.success) {
                    window.location.href = buildRedirectUrl(tableId, 'saved');
                } else {
                    alert(response.data && response.data.message ? response.data.message : 'Error saving item.');
                }
            });
        });

        $container.on('submit', '.wps-table-form', function(e) {
            var $form = $(this);
            var bulkAction = $form.find('.wps-bulk-action-select').val();
            if (!bulkAction) {
                return;
            }
            e.preventDefault();

            var selected = [];
            $form.find('input[name="selected[]"]:checked').each(function() {
                selected.push($(this).val());
            });

            if (!selected.length) {
                alert('Select at least one item.');
                return;
            }

            $.post(ajaxurl, {
                action: ajaxAction,
                nonce: ajaxNonce,
                subaction: 'bulk',
                bulk_action: bulkAction,
                selected: selected
            }).done(function(response) {
                if (response.success) {
                    window.location.href = buildRedirectUrl(tableId, 'saved');
                } else {
                    alert(response.data && response.data.message ? response.data.message : 'Error applying bulk action.');
                }
            });
        });

        $container.on('change', '.wps-select-all', function() {
            var checked = $(this).is(':checked');
            $container.find('input[name="selected[]"]').prop('checked', checked);
        });

        var $query = $container.find('.wps-table-query');
        var $results = $container.find('.wps-table-results');
        var $count = $container.find('.wps-table-count');
        var pendingQuery = null;
        var searchTimer = null;

        /**
         * The page URL for a query, so a reload or a shared link shows the same rows.
         *
         * @param {Array} fields - The query form's serialized fields.
         * @param {number} page - Page number.
         * @return {string}
         */
        function queryUrl(fields, page) {
            var url = new URL(window.location.href);
            Array.from(url.searchParams.keys()).forEach(function(key) {
                if (key === 'wps_search' || key === 'wps_paged' || key.indexOf('wps_filter') === 0) {
                    url.searchParams.delete(key);
                }
            });
            fields.forEach(function(field) {
                if (field.value !== '') {
                    url.searchParams.set(field.name, field.value);
                }
            });
            if (page > 1) {
                url.searchParams.set('wps_paged', String(page));
            }
            return url.toString();
        }

        /**
         * Replace the rows with the server's answer for the current controls.
         *
         * @param {number} page - Page to list.
         * @param {string} [focusRel] - Page link to focus afterwards, since the one clicked is replaced.
         */
        function refreshResults(page, focusRel) {
            var fields = $query.serializeArray().filter(function(field) {
                return field.name === 'wps_search' || field.name.indexOf('wps_filter') === 0;
            });
            var payload = {
                action: ajaxAction,
                nonce: ajaxNonce,
                subaction: 'query',
                wps_paged: page
            };
            fields.forEach(function(field) {
                payload[field.name] = field.value;
            });

            if (pendingQuery) {
                pendingQuery.abort();
            }
            $container.attr('aria-busy', 'true');

            var request = $.post(ajaxurl, payload);
            pendingQuery = request;

            request.done(function(response) {
                if (!response || !response.success) {
                    $count.text(response && response.data && response.data.message ? response.data.message : 'Error loading items.');
                    return;
                }
                $results.html(response.data.html);
                $count.text(response.data.message);
                if (response.data.rows) {
                    rows = response.data.rows;
                }
                window.history.replaceState(null, '', queryUrl(fields, response.data.page));

                // On the first or last page the link in that direction is gone,
                // so focus the one back the other way.
                if (focusRel) {
                    var $link = $results.find('.wps-table-page-link[rel="' + focusRel + '"]');
                    if (!$link.length) {
                        $link = $results.find('.wps-table-page-link[rel="' + (focusRel === 'next' ? 'prev' : 'next') + '"]');
                    }
                    $link.trigger('focus');
                }
            }).always(function() {
                if (pendingQuery === request) {
                    pendingQuery = null;
                    $container.removeAttr('aria-busy');
                }
            });
        }

        $query.on('input', '.wps-table-search', function() {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(function() {
                refreshResults(1);
            }, 300);
        });

        $query.on('change', '.wps-table-filter', function() {
            refreshResults(1);
        });

        $query.on('submit', function(e) {
            e.preventDefault();
            window.clearTimeout(searchTimer);
            refreshResults(1);
        });

        $container.on('click', '.wps-table-page-link', function(e) {
            e.preventDefault();
            var page = parseInt($(this).data('page'), 10) || 1;
            // First and last carry no rel: after them, focus moves inward.
            refreshResults(page, $(this).attr('rel') || (page === 1 ? 'next' : 'prev'));
        });

        $container.on('click', 'th[data-sort-key]', function() {
            var $th = $(this);
            var $table = $container.find('table');
            var colIndex = $th.index();
            var current = $th.data('sort-direction') || 'none';
            var next = current === 'asc' ? 'desc' : 'asc';
            $th.data('sort-direction', next);
            applySort($table, colIndex, next);
        });
    });

    // Initialize conditional visibility for regular settings forms (non-table).
    var conditionalConfig = window.wpsSettingsConditionals || {};
    var controllingFields = conditionalConfig.controllingFields || [];

    if (controllingFields.length) {
        // Find all settings forms that might have conditional fields.
        $('form').each(function() {
            var $form = $(this);
            var hasConditionals = $form.find(
                '.wps-field-wrapper[data-conditions], .wps-section-wrapper[data-conditions]'
            ).length > 0;

            if (!hasConditionals) {
                return;
            }

            // Apply initial visibility.
            applyConditionalVisibility($form);

            // Set up change listeners for controlling fields.
            controllingFields.forEach(function(fieldSlug) {
                $form.on('change', '[name="' + fieldSlug + '"]', function() {
                    applyConditionalVisibility($form);
                });
            });
        });
    }
})(jQuery);
