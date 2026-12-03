(function () {
  'use strict';
  var root = document.querySelector('[data-dxf-bulk-print]');
  var button = document.querySelector('[data-dxf-print-button]');
  var status = document.querySelector('[data-dxf-print-status]');
  if (!root || !button || !status) return;
  var items = Array.prototype.slice.call(root.querySelectorAll('[data-dxf-print-item]'));
  button.addEventListener('click', function () { window.print(); });

  async function render() {
    if (!window.docx || typeof window.docx.renderAsync !== 'function') throw new Error('Document renderer unavailable.');
    for (var i = 0; i < items.length; i++) {
      var item = items[i];
      var form = new FormData();
      form.append('csrf_token', root.getAttribute('data-csrf') || '');
      form.append('id', item.getAttribute('data-id') || '');
      form.append('version', item.getAttribute('data-version') || '');
      var response = await fetch(root.getAttribute('data-preview-url'), {
        method: 'POST', credentials: 'same-origin', body: form,
        headers: { Accept: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' }
      });
      if (!response.ok || !(response.headers.get('Content-Type') || '').startsWith('application/vnd.openxmlformats-officedocument.wordprocessingml.document')) throw new Error('Document preview failed.');
      var target = item.querySelector('[data-dxf-print-document]');
      await window.docx.renderAsync(await response.arrayBuffer(), target, target, {
        breakPages: true, ignoreLastRenderedPageBreak: false, renderHeaders: true,
        renderFooters: true, renderFootnotes: true, renderEndnotes: true,
        renderComments: false, renderAltChunks: false, useBase64URL: true
      });
      target.querySelectorAll('.docx-wrapper section.docx').forEach(function (page) {
        var pageWidth = parseFloat(page.style.width);
        var pageHeight = parseFloat(page.style.minHeight);
        if (!pageWidth || !pageHeight) return;
        page.querySelectorAll('img').forEach(function (image) {
          var anchor = image.parentElement;
          var imageWidth = parseFloat(image.style.width);
          var imageHeight = parseFloat(image.style.height);
          if (!anchor || anchor.tagName !== 'DIV' || parseFloat(anchor.style.width) !== 0 || parseFloat(anchor.style.height) !== 0
            || !imageWidth || !imageHeight || imageWidth < pageWidth * 0.9 || imageHeight < pageHeight * 0.9) return;
          var article = page.querySelector(':scope > article');
          anchor.style.position = 'absolute'; anchor.style.left = '0'; anchor.style.top = '0'; anchor.style.zIndex = '0';
          image.style.position = 'relative'; image.style.maxWidth = 'none';
          page.insertBefore(anchor, page.firstChild); page.style.overflow = 'hidden';
          if (article) { article.style.position = 'relative'; article.style.zIndex = '1'; }
        });
      });
    }
    status.textContent = root.getAttribute('data-ready') || 'Documents are ready to print.';
    button.disabled = false;
  }
  render().catch(function () { status.textContent = root.getAttribute('data-error') || 'Some documents could not be prepared.'; });
}());
