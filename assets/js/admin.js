(function () {
  'use strict';

  var root = document.querySelector('.dxf-admin');
  if (!root) return;
  var menus = Array.prototype.slice.call(root.querySelectorAll('[data-dxf-overflow]'));

  function closeAll(except) {
    menus.forEach(function (details) {
      if (details === except) return;
      details.open = false;
    });
  }

  menus.forEach(function (details) {
    var menu = details.querySelector('.dxf-overflow-menu');
    var trigger = details.querySelector('summary');
    if (!menu || !trigger) return;
    var home = details;

    function place() {
      var rect = trigger.getBoundingClientRect();
      var gap = 6;
      var height = menu.offsetHeight;
      var below = rect.bottom + gap;
      var top = below + height <= window.innerHeight - 8 ? below : Math.max(8, rect.top - height - gap);
      var left = Math.min(Math.max(8, rect.right - menu.offsetWidth), Math.max(8, window.innerWidth - menu.offsetWidth - 8));
      menu.style.top = top + 'px';
      menu.style.left = left + 'px';
      menu.style.maxHeight = Math.max(140, window.innerHeight - 16) + 'px';
      menu.style.overflowY = 'auto';
    }

    details.addEventListener('toggle', function () {
      if (details.open) {
        closeAll(details);
        document.body.appendChild(menu);
        menu.classList.add('dxf-overflow-menu--portal');
        menu.style.visibility = 'hidden';
        place();
        requestAnimationFrame(function () {
          place();
          menu.style.visibility = 'visible';
          var firstAction = menu.querySelector('a, button');
          if (firstAction) firstAction.focus({ preventScroll: true });
        });
      } else {
        if (menu.contains(document.activeElement)) trigger.focus({ preventScroll: true });
        menu.classList.remove('dxf-overflow-menu--portal');
        menu.style.top = '';
        menu.style.left = '';
        menu.style.maxHeight = '';
        menu.style.overflowY = '';
        home.appendChild(menu);
      }
    });

    menu.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        event.preventDefault();
        details.open = false;
        trigger.focus({ preventScroll: true });
      }
    });
  });

  window.addEventListener('scroll', function () { closeAll(null); }, true);
  window.addEventListener('resize', function () { closeAll(null); });
  var results = root.querySelector('[data-dxf-results]') || (root.hasAttribute('data-dxf-results') ? root : null);
  if (results) {
    var key = 'dxf-results-columns';
    var toggles = Array.prototype.slice.call(results.querySelectorAll('[data-dxf-column-toggle]'));
    var visible = {};
    try { visible = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (error) { visible = {}; }
    function applyColumns() {
      toggles.forEach(function (toggle) {
        var column = toggle.getAttribute('data-dxf-column-toggle');
        toggle.checked = visible[column] !== false;
        results.querySelectorAll('[data-dxf-column="' + column + '"]').forEach(function (cell) { cell.hidden = !toggle.checked; });
      });
    }
    toggles.forEach(function (toggle) { toggle.addEventListener('change', function () { visible[toggle.getAttribute('data-dxf-column-toggle')] = toggle.checked; try { localStorage.setItem(key, JSON.stringify(visible)); } catch (error) {} applyColumns(); }); });
    applyColumns();
    var checkboxes = Array.prototype.slice.call(results.querySelectorAll('[data-dxf-select-row]'));
    var all = results.querySelector('[data-dxf-select-all]');
    var count = results.querySelector('[data-dxf-selected-count]');
    function updateSelection() {
      var chosen = checkboxes.filter(function (box) { return box.checked; }).length;
      if (count) count.textContent = chosen + ' ' + (results.getAttribute('data-dxf-selected-label') || 'selected');
      if (all) { all.checked = chosen > 0 && chosen === checkboxes.length; all.indeterminate = chosen > 0 && chosen < checkboxes.length; }
    }
    if (all) all.addEventListener('change', function () { checkboxes.forEach(function (box) { box.checked = all.checked; }); updateSelection(); });
    checkboxes.forEach(function (box) { box.addEventListener('change', updateSelection); });
    updateSelection();
    var bulk = results.querySelector('#dxf-bulk-results');
    if (bulk) {
      var action = bulk.querySelector('[name="decision"]');
      var reasonField = bulk.querySelector('[data-dxf-reason-field]');
      var reason = bulk.querySelector('[name="reason"]');
      var submit = bulk.querySelector('[data-dxf-bulk-submit]');
      function syncBulkAction() {
        var value = action.value;
        var readOnly = value === 'download_pdf' || value === 'print_selected';
        var needsReason = value === 'reject' || value === 'revoke_receipt';
        reasonField.hidden = !needsReason;
        reason.disabled = !needsReason;
        reason.required = needsReason;
        bulk.action = results.getAttribute(value === 'download_pdf' ? 'data-dxf-download-url' : value === 'print_selected' ? 'data-dxf-print-url' : 'data-dxf-review-url');
        bulk.target = value === 'print_selected' ? '_blank' : '_self';
        if (submit) submit.textContent = readOnly ? action.options[action.selectedIndex].textContent : (results.getAttribute('data-dxf-apply-label') || 'Apply to selected');
      }
      action.addEventListener('change', syncBulkAction);
      syncBulkAction();
      bulk.addEventListener('submit', function (event) {
        var selected = checkboxes.filter(function (box) { return box.checked; });
        var decision = action.value;
        var invalid = '';
        if (!selected.length) invalid = 'data-dxf-select-required';
        else if ((decision === 'download_pdf' || decision === 'print_selected') && selected.length > 20) invalid = 'data-dxf-select-limit';
        else if (decision === 'reject' && selected.some(function (box) { return box.getAttribute('data-dxf-status') !== 'pending'; })) invalid = 'data-dxf-pending-only';
        else if (decision === 'revoke_receipt' && selected.some(function (box) { return box.getAttribute('data-dxf-revoked') === '1'; })) invalid = 'data-dxf-revoke-only';
        else if (decision === 'download_pdf' && selected.some(function (box) { return box.getAttribute('data-dxf-can-pdf') !== '1'; })) invalid = 'data-dxf-pdf-only';
        else if (decision === 'print_selected' && selected.some(function (box) { return box.getAttribute('data-dxf-can-print') !== '1'; })) invalid = 'data-dxf-print-only';
        if (invalid) { event.preventDefault(); window.alert(results.getAttribute(invalid) || 'The selected results are not eligible for this action.'); return; }
        if ((decision === 'reject' || decision === 'revoke_receipt') && !window.confirm(results.getAttribute('data-dxf-bulk-confirm') || 'Apply this action to the selected results?')) event.preventDefault();
      });
    }
  }
})();
