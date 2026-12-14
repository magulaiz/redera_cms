const setupFile = require('../../../nightwatchSetupFile');

// Matched as href suffixes: the theme's own path varies with where the
// project is installed, so only the part below the theme root is asserted.
const preloadFontPaths = [
  'fonts/metropolis/Metropolis-Regular.woff2',
  'fonts/metropolis/Metropolis-SemiBold.woff2',
  'fonts/metropolis/Metropolis-Bold.woff2',
  'fonts/lora/lora-v14-latin-regular.woff2',
];

module.exports = {
  '@tags': ['core', 'olivero'],
  before(browser) {
    browser.drupalInstall({
      setupFile: setupFile('TestSiteOliveroInstallTestScript.php'),
      installProfile: 'minimal',
    });
  },
  after(browser) {
    browser.drupalUninstall();
  },
  'Verify font loading': (browser) => {
    browser
      .drupalRelativeURL('/')
      .waitForElementVisible('body')
      // Check that <link rel="preload"> tags properly reference font.
      .execute(
        // eslint-disable-next-line func-names, prefer-arrow-callback, no-shadow
        function (preloadFontPaths) {
          let selectorsExist = true;
          preloadFontPaths.forEach((path) => {
            if (!document.head.querySelector(`[href$="${path}"]`)) {
              selectorsExist = false;
            }
          });

          return selectorsExist;
        },
        [preloadFontPaths],
        (result) => {
          browser.assert.ok(
            result.value,
            'Check that <link rel="preload"> tags properly reference font.',
          );
        },
      )
      // Check that the CSS @font-face declaration has loaded the font.
      .execute(
        // eslint-disable-next-line func-names, prefer-arrow-callback, no-shadow
        function () {
          document.fonts.load('16px metropolis');
          document.fonts.load('16px Lora');
          return (
            document.fonts.check('16px metropolis') &&
            document.fonts.check('16px Lora')
          );
        },
        [],
        (result) => {
          browser.assert.ok(
            result.value,
            'Check that the CSS @font-face declaration has loaded the font.',
          );
        },
      );
  },
};
