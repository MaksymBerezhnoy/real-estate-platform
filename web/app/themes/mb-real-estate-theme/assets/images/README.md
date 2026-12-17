# Theme images

| File | Used in | Source | Author | License |
| --- | --- | --- | --- | --- |
| `hero-kyiv-podil.webp` | `patterns/hero.php` | [Pexels, photo 3457981](https://www.pexels.com/photo/aerial-photo-of-cityscape-3457981/) | [Andrey Matsiievskyi](https://www.pexels.com/@andrey-matsiievskyi-1864204/) | [Pexels License](https://www.pexels.com/license/) |
| `district-podilskyi.webp` | `patterns/districts.php` | [Pexels, photo 2787267](https://www.pexels.com/photo/vehicles-on-road-beside-sea-2787267/) | [Atlantic Ambience](https://www.pexels.com/@freestockpro/) | [Pexels License](https://www.pexels.com/license/) |
| `district-pecherskyi.webp` | `patterns/districts.php` | [Pexels, photo 14056950](https://www.pexels.com/photo/landscape-photography-of-the-paton-bridge-in-kyiv-ukraine-14056950/) | [Nadin Nandin](https://www.pexels.com/@nadin-nandin-134952564/) | [Pexels License](https://www.pexels.com/license/) |
| `district-dniprovskyi.webp` | `patterns/districts.php` | [Pexels, photo 13102335](https://www.pexels.com/photo/aerial-view-of-colorful-city-buildings-in-kyiv-ukraine-13102335/) | [KHALED KFM](https://www.pexels.com/@khaled-kfm-11440920/) | [Pexels License](https://www.pexels.com/license/) |

The photos are files 159, 158, 160 and 59 of `data/photos.json`, converted to WebP. The hero is
1920 x 1280 px, the districts are cut to 1000 x 500 px, which is enough for a tile on a screen with double
density:

```bash
cwebp -m 6 -q 70 -metadata none data/photos/159-hero-city-kyiv-podil-sunset.jpg -o hero-kyiv-podil.webp
cwebp -m 6 -q 70 -metadata none -crop 0 120 1920 960 -resize 1000 500 data/photos/158-hero-city-kyiv-dnipro-podil.jpg -o district-podilskyi.webp
cwebp -m 6 -q 70 -metadata none -crop 0 200 1920 960 -resize 1000 500 data/photos/160-hero-city-kyiv-paton-bridge.jpg -o district-pecherskyi.webp
cwebp -m 6 -q 70 -metadata none -crop 0 200 1920 960 -resize 1000 500 data/photos/59-apartment-building-comfort-town-kyiv-aerial.jpg -o district-dniprovskyi.webp
```

A district gets only a photo that really shows it, or a view from it: the Paton Bridge is taken from the
Pechersk hills, and 59 is the Comfort Town estate. The photos keep their own license: the GPL of the theme
does not cover them.
