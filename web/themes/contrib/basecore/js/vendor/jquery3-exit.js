(function(){
  try {
    if (window._jq_prev) {
      // Restore previous global jQuery/$ (4.x)
      window.jQuery = window._jq_prev;
      window.$ = window._jq_prev;
      try { delete window._jq_prev; } catch (e) { window._jq_prev = undefined; }
    }
  } catch (e) {}
})();

