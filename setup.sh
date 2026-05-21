#!/bin/bash
# DMS Pro — First-time setup & cache fix
# Run: bash setup.sh

set -e

echo "🚀 DMS Pro Setup"
echo "=========================="

# 1. Create required storage directories
echo "📁 Creating storage directories..."
mkdir -p storage/framework/cache/data
mkdir -p storage/framework/sessions
mkdir -p storage/framework/views
mkdir -p storage/logs
mkdir -p public/storage

# 2. Fix permissions
echo "🔑 Setting permissions..."
chmod -R 775 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# 3. Clear caches
echo "🧹 Clearing caches..."
php artisan config:clear 2>/dev/null || true
php artisan cache:clear  2>/dev/null || true
php artisan view:clear   2>/dev/null || true
php artisan route:clear  2>/dev/null || true

# 4. Create storage symlink
echo "🔗 Creating storage symlink..."
php artisan storage:link 2>/dev/null || true

# 5. Run migrations
echo "🗄️  Running migrations..."
php artisan migrate --force

# 6. Seed database
echo "🌱 Seeding database..."
php artisan db:seed --force

echo ""
echo "✅ Setup complete!"
echo ""
echo "📋 OCR Support:"
echo "   For image OCR (JPG/PNG) install: sudo apt-get install tesseract-ocr"
echo "   For PDF text:                    sudo apt-get install poppler-utils"
