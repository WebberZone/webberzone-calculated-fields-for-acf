#!/bin/bash
# Build the distribution zips.
#   ./build-zip.sh        GitHub release zip, with the updater: build/webberzone-calculated-fields-for-acf.zip
#   ./build-zip.sh wporg  wordpress.org zip, without it: build/wporg/webberzone-calculated-fields-for-acf.zip

set -e

PLUGIN_SLUG="webberzone-calculated-fields-for-acf"
TARGET="${1:-github}"
if [ "$TARGET" = "wporg" ]; then
    BUILD_DIR="build/wporg"
else
    BUILD_DIR="build"
fi
TEMP_DIR="$BUILD_DIR/$PLUGIN_SLUG"

echo "Creating $TARGET zip for $PLUGIN_SLUG..."

# Remove only this target's own output; the :? guards stop on an empty variable.
rm -rf "./${BUILD_DIR:?}/${PLUGIN_SLUG:?}"
rm -f "./${BUILD_DIR:?}/${PLUGIN_SLUG:?}.zip"
mkdir -p "$TEMP_DIR"

echo "Copying plugin files..."
rsync -a --exclude-from=- . "$TEMP_DIR/" <<EXCLUDE
.*
.git/
.github/
node_modules/
phpcompat-tools/
phpunit/
/tests/
/build/
vendor/
docs/
dev-helpers/
_layouts/
_includes/
/site-assets/
wporg-assets/
/_site/
_config.yml
Gemfile
Gemfile.lock
favicon.ico
/index.md
*.dist
*.neon
composer.json
composer.lock
phpstan-bootstrap.php
build-zip.sh
CLAUDE.md
AGENTS.md
README.md
EXCLUDE

if [ "$TARGET" = "wporg" ]; then
    rm -f "./${TEMP_DIR:?}/includes/class-updater.php"
    sed -i.bak -e '/^ \* GitHub Plugin URI:/d' -e '/^ \* Update URI:/d' "$TEMP_DIR/$PLUGIN_SLUG.php"
    rm -f "./${TEMP_DIR:?}/${PLUGIN_SLUG:?}.php.bak"
else
    # Installed afresh in the build folder, so dev packages in the checkout never reach the autoloader.
    echo "Installing runtime dependencies..."
    cp composer.json composer.lock "$TEMP_DIR/"
    composer install --working-dir="$TEMP_DIR" --no-dev --optimize-autoloader --classmap-authoritative --no-scripts --no-plugins --no-interaction --quiet
    rm -f "./${TEMP_DIR:?}/composer.json" "./${TEMP_DIR:?}/composer.lock"
fi

echo "Creating zip file..."
( cd "$BUILD_DIR" && zip -rq "$PLUGIN_SLUG.zip" "$PLUGIN_SLUG/" )

echo "Distribution zip created: $BUILD_DIR/$PLUGIN_SLUG.zip"
unzip -l "$BUILD_DIR/$PLUGIN_SLUG.zip" | tail -1
