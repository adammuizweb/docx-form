(function () {
  'use strict';
  var root = document.querySelector('[data-dxf-template-inspect]');
  if (!root) return;
  var request = root.querySelector('[data-dxf-preview-request]');
  var output = root.querySelector('[data-dxf-rendered-document]');
  var status = root.querySelector('[data-dxf-document-status]');
  var renderButton = root.querySelector('[data-dxf-render-document]');
  var printButton = root.querySelector('[data-dxf-print-document]');
  var sampleValues = root.querySelector('[data-dxf-sample-values]');
  var requestController = null;
  var renderSequence = 0;
  var labels = {};
  try { labels = JSON.parse(root.getAttribute('data-dxf-labels') || '{}'); } catch (error) { labels = {}; }

  // Keep full-page DOCX artwork behind the text, as on the public form preview.
  function positionPageArtwork(container) {
    container.querySelectorAll('.docx-wrapper section.docx').forEach(function (page) {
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
        var crop = image.style.clipPath.match(/^rect\(\s*([\d.]+)%/);
        var scale = image.style.transform.match(/scale\(\s*[\d.]+\s*,\s*([\d.]+)\s*\)/);
        anchor.classList.add('dxf-docx-page-artwork');
        anchor.style.position = 'absolute';
        anchor.style.left = '0';
        anchor.style.top = '0';
        anchor.style.zIndex = '0';
        anchor.style.pointerEvents = 'none';
        image.style.position = 'relative';
        image.style.maxWidth = 'none';
        if (crop && scale && image.style.height.endsWith('pt')) {
          image.style.transformOrigin = 'top left';
          image.style.top = ((parseFloat(image.style.top) || 0) - imageHeight * parseFloat(crop[1]) / 100 * parseFloat(scale[1])) + 'pt';
        }
        page.insertBefore(anchor, page.firstChild);
        page.style.overflow = 'hidden';
        if (article) {
          article.style.position = 'relative';
          article.style.zIndex = '1';
        }
      });
    });
    container.querySelectorAll('.docx-wrapper span').forEach(function (span) {
      if (span.style.borderColor !== 'rgb(43, 108, 176)' || span.style.borderStyle !== 'solid') return;
      span.style.borderRadius = '5px';
      span.style.padding = '0 8px';
      span.style.boxDecorationBreak = 'clone';
    });
  }

  function fitRenderedPages() {
    var wrapper = output.querySelector('.docx-wrapper');
    if (!wrapper) return;
    wrapper.style.zoom = '1';
    var availableWidth = Math.max(0, output.clientWidth - 16);
    var documentWidth = wrapper.scrollWidth;
    if (!availableWidth || !documentWidth) return;
    wrapper.style.zoom = String(Math.min(1, availableWidth / documentWidth));
  }

  async function render() {
    if (!window.docx || typeof window.docx.renderAsync !== 'function') {
      status.textContent = labels.unavailable || 'The document preview is temporarily unavailable.';
      return;
    }
    if (requestController) requestController.abort();
    requestController = new AbortController();
    var current = ++renderSequence;
    renderButton.disabled = true;
    printButton.disabled = true;
    status.textContent = labels.loading || 'Rendering document preview...';
    output.setAttribute('aria-busy', 'true');
    try {
      var response = await fetch(root.getAttribute('data-dxf-preview-url'), {
        method: 'POST', body: new FormData(request), credentials: 'same-origin',
        headers: { Accept: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' },
        signal: requestController.signal
      });
      var type = response.headers.get('Content-Type') || '';
      if (!response.ok || !type.startsWith('application/vnd.openxmlformats-officedocument.wordprocessingml.document')) {
        var payload = await response.json().catch(function () { return {}; });
        throw new Error(payload.error || labels.unavailable || 'The document preview is temporarily unavailable.');
      }
      var next = document.createElement('div');
      next.className = 'dxf-rendered-root';
      await window.docx.renderAsync(await response.arrayBuffer(), next, next, {
        breakPages: true, ignoreLastRenderedPageBreak: false, renderHeaders: true,
        renderFooters: true, renderFootnotes: true, renderEndnotes: true,
        renderComments: false, renderAltChunks: false, useBase64URL: true
      });
      if (current !== renderSequence) return;
      positionPageArtwork(next);
      output.textContent = '';
      while (next.firstChild) output.appendChild(next.firstChild);
      fitRenderedPages();
      printButton.disabled = false;
      status.textContent = labels.ready || 'Document preview updated.';
    } catch (error) {
      if (current !== renderSequence || error.name === 'AbortError') return;
      output.textContent = '';
      status.textContent = error.message || labels.unavailable || 'The document preview is temporarily unavailable.';
    } finally {
      if (current === renderSequence) {
        output.setAttribute('aria-busy', 'false');
        renderButton.disabled = false;
        requestController = null;
      }
    }
  }

  renderButton.addEventListener('click', render);
  if (sampleValues) sampleValues.addEventListener('change', render);
  if (root.classList.contains('dxf-result-editor')) {
    var previewTimer = null;
    var schedulePreview = function () {
      clearTimeout(previewTimer);
      previewTimer = setTimeout(render, 650);
    };
    request.addEventListener('input', schedulePreview);
    request.addEventListener('change', schedulePreview);
  }
  window.addEventListener('resize', fitRenderedPages);
  printButton.addEventListener('click', function () {
    root.classList.add('dxf-print-document');
    window.print();
  });
  window.addEventListener('afterprint', function () { root.classList.remove('dxf-print-document'); });
  render();
}());
