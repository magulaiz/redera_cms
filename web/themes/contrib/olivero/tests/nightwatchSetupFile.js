/**
 * @file
 *
 * Resolves a TestSite setup script to a path drupalInstall() can use.
 *
 * Nightwatch runs with its working directory set to <drupal root>/core, and
 * core/scripts/test-site.php resolves --setup-file after chdir()ing to the
 * Drupal root. Olivero no longer sits at a fixed path inside core, so the
 * path has to be derived at runtime from this file's own location.
 */

'use strict';

const path = require('node:path');

module.exports = (fileName) => {
  const drupalRoot = path.resolve(process.cwd(), '..');
  const absolute = path.resolve(__dirname, 'TestSite', fileName);
  const relative = path.relative(drupalRoot, absolute);
  // A theme checked out inside the docroot gets a root-relative path. A
  // symlinked or out-of-tree checkout falls back to the absolute path, which
  // file_exists() in TestSiteInstallCommand handles just as well.
  return relative.startsWith('..') ? absolute : relative;
};
