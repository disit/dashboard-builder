/* Dictionary grid shared by both Translation Manager layouts. */
var translationDictionaryTable = (function ($) {
    'use strict';
    var grid, request, selected = new Set(), outcomes = new Map(), targets, limit;
    var startButton, canStart = false;

    function eligible(row) {
        return row.menuText !== null && targets.has(String(row.language).trim().toLowerCase());
    }

    function updateButton() {
        if (!startButton) return;
        startButton.textContent = selected.size ? 'Translate (' + selected.size + ')' : 'Translate';
        startButton.disabled = !canStart || !limit || !selected.size || selected.size > limit;
        startButton.title = !limit ? 'Selection unavailable. See the translation log.' : selected.size > limit ? 'Select at most ' + limit + ' rows per run.' :
            'Translate checked rows into their listed languages, replacing existing translations.';
    }

    function setLimit(value) {
        if (!Number.isInteger(value) || value < 1 || value === limit) return;
        limit = value;
        if (grid) grid.draw('page');
        updateButton();
    }

    function action(label, css, callback, id) {
        return '<button type="button" class="' + css + ' edit_file" onclick="' + callback + '(' +
            (label === 'EDIT' ? '' : 'this,') + id + ')">' + label + '</button>';
    }

    function init() {
        var table = $('#value_table'), panel = document.getElementById('translation-auto');
        startButton = document.getElementById('translation-auto-selected');
        targets = new Set(JSON.parse(panel ? panel.getAttribute('data-targets') || '[]' : '[]'));
        if (!limit && panel) setLimit(Number(panel.getAttribute('data-max-items')));
        var text = $.fn.dataTable.render.text();
        var columns = [
            {data: 'id'}, {data: 'menuText', render: text, defaultContent: ''},
            {data: 'language', render: text, defaultContent: ''},
            {data: 'translatedText', className: 'dictionary-value', render: function (value, type) {
                if (value === null) return 'NULL';
                return type === 'display' ? text.display(value) : value;
            }},
            {data: 'id', className: 'all dictionary-translate', width: '1%', orderable: false, searchable: false, render: function (id, type, row) {
                if (type !== 'display') return '';
                return '<input type="checkbox" class="translation-row-check" aria-label="Translate row ' + id +
                    '" value="' + id + '"' + (limit && eligible(row) ? '' : ' disabled') +
                    (selected.has(id) ? ' checked' : '') + '>';
            }},
            {data: 'id', render: function (id) { return action('EDIT','editDashBtn','function_edit',id); }},
            {data: 'id', render: function (id) { return action('NULL','viewDashBtn','function_null',id); }}
        ];
        if (table.find('th.dictionary-delete').length)
            columns.push({data: 'id', render: function (id) { return action('DELETE','delDashBtn','function_delete',id); }});
        grid = table.DataTable({
            columns: columns, rowId: 'DT_RowId', deferRender: true, responsive: true, info: false,
            lengthMenu: [5, 10, 20, 50], pageLength: 20, pagingType: 'full_numbers',
            dom: '<"pull-left"l><"pull-right"f>tip',
            language: {paginate: {first: 'First', last: 'Last', next: 'Next >>', previous: '<< Prev'}, lengthMenu: 'Show  _MENU_ '},
            rowCallback: function (node, row) {
                $('.dictionary-value', node).toggleClass('null-value', row.translatedText === null);
                var cell = node.querySelector('.translation-row-check');
                if (!cell) return;
                cell.checked = selected.has(row.id);
                cell.disabled = !limit || !eligible(row);
                var note = outcomes.get(row.id);
                var tag = cell.parentNode.querySelector('small');
                if (note && !tag) { tag = document.createElement('small'); cell.parentNode.appendChild(tag); }
                if (tag) tag.textContent = note ? ' ' + note : '';
            }
        });
        table.on('change', '.translation-row-check', function () {
            var id = Number(this.value);
            if (this.checked && !limit) { this.checked = false; return; }
            if (this.checked && selected.size >= limit) {
                this.checked = false;
                window.alert('Select at most ' + limit + ' rows per run.');
                return;
            }
            if (this.checked) selected.add(id); else selected.delete(id);
            updateButton();
        });
        updateButton();
    }

    function load(language) {
        if (!grid) init();
        if (request) request.abort();
        request = $.ajax({url: 'translatemenu.php', data: {action: 'get_data', lang: language || ''}, dataType: 'json'})
            .done(function (rows) {
                rows.forEach(function (row) {
                    row.id = Number(row.id);
                    row.DT_RowId = 'dictionary-' + row.id;
                    if (!eligible(row)) selected.delete(row.id);
                });
                grid.clear().rows.add(rows).draw();
                updateButton();
            }).always(function () { request = null; });
    }

    function applyResults(ids, rows, accepted) {
        if (!grid) return;
        // A language-filter request started earlier may still carry older values.
        if (request) {
            request.always(function () { applyResults(ids, rows, accepted); });
            return;
        }
        var found = new Set();
        rows.forEach(function (row) {
            var id = Number(row.id), record = grid.row('#dictionary-' + id);
            found.add(id);
            if (accepted || !eligible(row)) selected.delete(id);
            var note = ['review','failed','skipped_changed'].indexOf(row.status) >= 0 ?
                row.status + (row.error_code ? ' · ' + row.error_code : '') : '';
            if (note) outcomes.set(id, note); else outcomes.delete(id);
            if (record.any()) record.data(Object.assign({}, record.data(), row, {id: id}));
        });
        ids.forEach(function (id) {
            if (!found.has(id)) { selected.delete(id); outcomes.delete(id); grid.row('#dictionary-' + id).remove(); }
        });
        grid.draw(false);
        updateButton();
    }

    return {
        load: load,
        ids: function () { return Array.from(selected); },
        setLimit: setLimit,
        setAvailable: function (value) { canStart = value; updateButton(); },
        applyResults: applyResults,
        row: function (id) { return grid.row('#dictionary-' + Number(id)); },
        deselect: function (id) { selected.delete(Number(id)); outcomes.delete(Number(id)); updateButton(); }
    };
})(jQuery);

