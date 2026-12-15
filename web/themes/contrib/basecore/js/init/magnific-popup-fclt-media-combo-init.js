(function ($, Drupal, drupalSettings, once) {
  Drupal.behaviors.mtMagnificPopuFcltMediaCombo = {
    attach: function (context, settings) {
      const element = once('mtMagnificPopupFcltMediaComboInit', ".mt-faculty-media-area .iframe-popup > a, .mt-faculty-media-area a.image-popup", context);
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
