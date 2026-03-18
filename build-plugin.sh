#!/bin/bash

# Exit on error, undefined variables, and pipe failures
set -euo pipefail

echo "🏗️  Building NowPost Magento 2 Module..."

MODULE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$MODULE_DIR"

# Define output directory
OUTPUT_DIR="dist"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)
PACKAGE_NAME="nowpost-module-click-collect-${TIMESTAMP}.tar.gz"

# Clean previous builds
echo "🧹 Cleaning up previous build artifacts..."
rm -rf "$OUTPUT_DIR"

# Create output directory
echo "📂 Creating output directory..."
mkdir -p "$OUTPUT_DIR"

# Create temporary staging directory
STAGING_DIR=$(mktemp -d)
trap "rm -rf $STAGING_DIR" EXIT

# Copy module files to staging (exclude dev/build files)
echo "📋 Staging module files..."
mkdir -p "$STAGING_DIR/NowPost/ClickCollect"

# Copy all module files except build artifacts and dev files
rsync -av \
  --exclude='dist' \
  --exclude='build-plugin.sh' \
  --exclude='.DS_Store' \
  --exclude='.git' \
  --exclude='.gitignore' \
  --exclude='node_modules' \
  --exclude='vendor' \
  --exclude='composer.lock' \
  --exclude='.claude' \
  . "$STAGING_DIR/NowPost/ClickCollect/"

# Verify critical files exist
echo "✅ Verifying module structure..."
if [ ! -f "$STAGING_DIR/NowPost/ClickCollect/registration.php" ]; then
  echo "❌ Error: registration.php not found in staging directory"
  exit 1
fi

if [ ! -f "$STAGING_DIR/NowPost/ClickCollect/composer.json" ]; then
  echo "❌ Error: composer.json not found in staging directory"
  exit 1
fi

# Create distributable archive
echo "📦 Creating distributable package..."
cd "$STAGING_DIR"
tar -czf "$MODULE_DIR/$OUTPUT_DIR/$PACKAGE_NAME" NowPost/

echo ""
echo "✅ Build complete!"
echo "📦 Package: $OUTPUT_DIR/$PACKAGE_NAME"
echo ""
echo "Installation instructions:"
echo "  1. Extract: tar -xzf $PACKAGE_NAME -C /path/to/magento/app/code/"
echo "  2. Enable:  bin/magento module:enable NowPost_ClickCollect"
echo "  3. Upgrade: bin/magento setup:upgrade"
echo "  4. Compile: bin/magento setup:di:compile"
echo "  5. Flush:   bin/magento cache:flush"
