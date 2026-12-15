// Force Slider Revolution runtime to use jQuery 3.
(function () {
  if (!window.jQ3) {
    return;
  }
  // Preserve the current jQuery/$ as jQ4 for other consumers if not already saved.
  if (!window.jQ4) {
    window.jQ4 = window.jQuery;
  }
  if (!window.$4) {
    window.$4 = window.$;
  }
  // Set globals back to jQ3 for Slider Revolution use.
  window.jQuery = window.jQ3;
  window.$ = window.jQ3;
})();
