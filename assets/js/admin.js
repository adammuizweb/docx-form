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
})();
