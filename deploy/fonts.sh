#!/usr/bin/env bash
# Liberation Serif (SIL OFL, metric-compatible with Times New Roman) into resources/fonts, from Ubuntu's own package.
set -euo pipefail
SRC=/usr/share/fonts/truetype
if ! find "$SRC" -name 'LiberationSerif-Regular.ttf' 2>/dev/null | grep -q .; then
  sudo apt-get update -qq && sudo apt-get install -y -qq fonts-liberation
fi
mkdir -p resources/fonts
for f in Regular Bold Italic; do
  cp -L "$(find "$SRC" -name "LiberationSerif-$f.ttf" | head -n 1)" resources/fonts/
done
ls -l resources/fonts
