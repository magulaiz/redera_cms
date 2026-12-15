jQuery(document).ready(function($) {
  var deferredPrompt;

 
  // Create and inject the install button with styles and Font Awesome icon
  const installButton = $(`
    <button id="installButton" 
            class="mt-button"
            style="display: none; position: fixed; right: 30px; bottom: 110px;">
      <i class="fas fa-download" style="margin-right: 8px;"></i>
      Install App
    </button>
  `);
  
  $('body').append(installButton);


  window.addEventListener('beforeinstallprompt', (e) => {

    // Prevent the mini-infobar from appearing on mobile
    e.preventDefault();

    deferredPrompt = e;
    // deferredPrompt.prompt();

    // Check if the app is already installed
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    
    if (isStandalone) return;

    // Show the install button
    installButton.show();

    installButton.on('click', () => {
      // Hide the install button
      installButton.hide();
      // Show the install prompt
      deferredPrompt.prompt();
      // Wait for the user to respond to the prompt
      deferredPrompt.userChoice.then((choiceResult) => {
        if (choiceResult.outcome === 'accepted') {
          console.log('User accepted the install prompt');
        } else {
          console.log('User dismissed the install prompt');
        }
        deferredPrompt = null;
      });
    });

    // Hide the install button after the user scrolls a bit
    $(window).on('scroll', function() {
      if ($(window).scrollTop() > 100) { // Adjust the scroll distance as needed
        installButton.hide();
      } else {
        installButton.show();
      }
    });

  });
  
});