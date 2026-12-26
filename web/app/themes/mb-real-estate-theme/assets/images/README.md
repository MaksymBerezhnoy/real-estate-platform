# Theme images

| File | Used in | Source | Author | License |
| --- | --- | --- | --- | --- |
| `hero-kyiv-podil.webp` | `patterns/hero.php` | [Pexels, photo 3457981](https://www.pexels.com/photo/aerial-photo-of-cityscape-3457981/) | [Andrey Matsiievskyi](https://www.pexels.com/@andrey-matsiievskyi-1864204/) | [Pexels License](https://www.pexels.com/license/) |
| `hero-kyiv-podil-map.webp`, `hero-kyiv-podil-lines.bin` | `patterns/hero.php`, the scene of the hero | made from `hero-kyiv-podil.webp` | the same | the same |
| `district-podilskyi.webp` | `patterns/districts.php` | [Pexels, photo 2787267](https://www.pexels.com/photo/vehicles-on-road-beside-sea-2787267/) | [Atlantic Ambience](https://www.pexels.com/@freestockpro/) | [Pexels License](https://www.pexels.com/license/) |
| `district-pecherskyi.webp` | `patterns/districts.php` | [Pexels, photo 14056950](https://www.pexels.com/photo/landscape-photography-of-the-paton-bridge-in-kyiv-ukraine-14056950/) | [Nadin Nandin](https://www.pexels.com/@nadin-nandin-134952564/) | [Pexels License](https://www.pexels.com/license/) |
| `district-dniprovskyi.webp` | `patterns/districts.php` | [Pexels, photo 13102335](https://www.pexels.com/photo/aerial-view-of-colorful-city-buildings-in-kyiv-ukraine-13102335/) | [KHALED KFM](https://www.pexels.com/@khaled-kfm-11440920/) | [Pexels License](https://www.pexels.com/license/) |
| `social-kyiv-podil.jpg` | `functions.php`, the preview of a link | the photo of `hero-kyiv-podil.webp` | the same | the same |
| `site-icon.svg`, `site-icon.png` | `functions.php`, the icon of the site | drawn for this theme: the sign of the logo in `theme.json` | the author of the theme | GPL-2.0-or-later, as the theme |

The photos are files 159, 158, 160 and 59 of `data/photos.json`, converted to WebP. The hero is
1920 x 1280 px, the districts are cut to 1000 x 500 px, which is enough for a tile on a screen with double
density:

```bash
cwebp -m 6 -q 70 -metadata none data/photos/159-hero-city-kyiv-podil-sunset.jpg -o hero-kyiv-podil.webp
cwebp -m 6 -q 70 -metadata none -crop 0 120 1920 960 -resize 1000 500 data/photos/158-hero-city-kyiv-dnipro-podil.jpg -o district-podilskyi.webp
cwebp -m 6 -q 70 -metadata none -crop 0 200 1920 960 -resize 1000 500 data/photos/160-hero-city-kyiv-paton-bridge.jpg -o district-pecherskyi.webp
cwebp -m 6 -q 70 -metadata none -crop 0 200 1920 960 -resize 1000 500 data/photos/59-apartment-building-comfort-town-kyiv-aerial.jpg -o district-dniprovskyi.webp
```

The scene of the hero needs two more files. The map keeps the depth of the photo, its water and the order in which the
city is built; the second file keeps the straight lines and the windows. The outlines of the buildings are drawn by hand
in the script, so another photo needs other ones. Python with `opencv-python` and `numpy` is required:

```bash
python3 bin/build-hero-story.py hero-kyiv-podil.webp .
```

The photo for the preview of a link is a JPEG, because not every messenger reads WebP, and has the 1200 x 630 px that
social networks ask for:

```bash
convert data/photos/159-hero-city-kyiv-podil-sunset.jpg -crop 1920x1008+0+170 +repage -resize 1200x630 \
  -strip -interlace Plane -sampling-factor 4:2:0 -quality 78 social-kyiv-podil.jpg
```

`site-icon.png` is a picture of `site-icon.svg`, taken from `tests/e2e/` with the browser of the tests. The colors of the
SVG are `primary` and `base` of `theme.json`: change them together. The square has no round corners, because a phone cuts
them itself.

```bash
npx playwright screenshot --viewport-size=512,512 "file://<path>/site-icon.svg" site-icon.png
```

A district gets only a photo that really shows it, or a view from it: the Paton Bridge is taken from the
Pechersk hills, and 59 is the Comfort Town estate. The photos keep their own license: the GPL of the theme
does not cover them.
