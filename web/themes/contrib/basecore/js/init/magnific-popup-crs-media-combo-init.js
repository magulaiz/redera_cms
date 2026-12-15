(function ($, Drupal, drupalSettings, once) {
  Drupal.behaviors.mtMagnificPopupCrsMediaCombo = {
    attach: function (context, settings) {
      const element = once('mtMagnificPopupCrsMediaComboInit', ".mt-course-media-area .iframe-popup > a, .mt-course-media-area a.image-popup", context);
      $(element).magnificPopup({
        disableOn: 700,
        type: "image",
        mainClass: "mfp-fade",
        removalDelay: 160,
        preloader: false,
        fixedContentPos: false,
        gallery: {
          enabled: true, // set to true to enable gallery
        },
        callbacks: {
          elementParse: function(item) {
             // the class name
             if(item.el[0].classList.contains('image-popup')) {
               item.type = 'image';
             } else {
               item.type = 'iframe';
             }
          }
        },
      });
    }
  };
})(window.jQ3 || jQuery, Drupal, drupalSettings, once);
