#!/bin/sh
# Run coding standards and PHPUnit from a Drupal Composer root.
# Usage: module=web/modules/contrib/arcgis scripts/run-checks.sh
set -eu
module=${module:-web/modules/contrib/arcgis}
vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,module,inc,install,test,profile,theme,yml "$module"
vendor/bin/phpstan analyse -c "$module/phpstan.neon.dist"
vendor/bin/phpunit -c web/core/phpunit.xml.dist "$module/tests/src"
node --test "$module/tests/viewer-lifecycle.test.cjs"
