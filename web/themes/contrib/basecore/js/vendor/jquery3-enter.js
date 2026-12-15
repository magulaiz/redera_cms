// Enter jQuery 3 scope for a wrapped plugin.
// If `window.jQ3` is not present (bridge not loaded),
// try to capture the current jQuery 3 instance on the fly
// and restore any previous global via noConflict(true).
(function(){
  try {
    // Fallback: create window.jQ3 if missing and current global is jQuery 3.
    if (!window.jQ3 && window.jQuery && window.jQuery.fn && /^3\./.test(window.jQuery.fn.jquery)) {
      // Capture the currently-loaded jQuery 3 and restore previous globals (if any).
      // This mirrors the logic in jquery3-bridge.js but is safe to run inline here.
      window.jQ3 = window.jQuery.noConflict(true);
    }

    if (window.jQ3) {
      // Save current global jQuery/$ (could be 4.x or restored core one) and switch to jQ3
      window._jq_prev = window.jQuery;
      window.jQuery = window.jQ3;
      window.$ = window.jQ3;
    }
  } catch (e) {}
})();
