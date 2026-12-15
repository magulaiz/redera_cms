// Capture jQuery 3 in a namespaced variable without replacing Drupal's global jQuery 4.
(function () {
  var jq3 = window.jQuery && window.jQuery.noConflict(true);
  if (jq3) {
    window.jQ3 = jq3;
    // noConflict(true) already restores the previous global (jQ4); leave it intact.
  }
})();
