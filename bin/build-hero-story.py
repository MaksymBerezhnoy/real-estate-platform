"""Builds the data of the home page story from the hero photo.

Reads hero-kyiv-podil.webp (1920 x 1280) and writes:
- hero-kyiv-podil-map.webp: red is the time a point appears, green the depth, blue the water;
- hero-kyiv-podil-lines.bin: little-endian uint16, the number of lines and of lights, then four numbers for each.

Usage: python3 build-hero-story.py <photo> <output directory>
Needs opencv-python and numpy.
"""

import sys

import cv2
import numpy as np

W, H, HORIZON = 1920, 1280, 492
photo = cv2.imread(sys.argv[1])
out = sys.argv[2]
rng = np.random.default_rng(7)
gray = cv2.cvtColor(photo, cv2.COLOR_BGR2GRAY)
ys, xs = np.mgrid[0:H, 0:W].astype(np.float32)


def mask(points):
    m = np.zeros((H, W), np.uint8)
    cv2.fillPoly(m, [np.array(points, np.int32)], 255)
    return m > 0


# Outlines of the main objects, the line they stand on, and their turn to be built.
OBJECTS = {
    "stack": ([(712, 412), (728, 412), (729, 562), (711, 562)], 562, 0.62),
    "tower": ([(880, 495), (935, 495), (938, 612), (880, 612)], 612, 0.56),
    "silo": ([(905, 558), (1058, 555), (1058, 632), (905, 632)], 632, 0.53),
    "chimney": ([(475, 510), (496, 510), (498, 682), (475, 682)], 682, 0.46),
    "houses": ([(666, 700), (782, 678), (786, 800), (724, 850), (668, 775)], 850, 0.34),
    "chapel": ([(1194, 655), (1256, 655), (1258, 800), (1194, 800)], 800, 0.36),
    "corner": ([(480, 812), (540, 798), (556, 830), (552, 935), (482, 945)], 945, 0.26),
    "mansion": ([(548, 830), (572, 802), (682, 802), (692, 830), (692, 912), (552, 916)], 916, 0.22),
    "hotel": ([(18, 640), (180, 600), (420, 598), (470, 645), (482, 705), (488, 925), (400, 952), (88, 948), (74, 735), (18, 700)], 952, 0.10),
    "ship": ([(1028, 890), (1142, 870), (1158, 1052), (1034, 1062)], 1062, 0.24),
    "station": ([(634, 950), (712, 930), (742, 900), (750, 838), (776, 780), (792, 780), (804, 838), (808, 905), (870, 940), (930, 1030), (918, 1145), (690, 1085), (655, 1035)], 1145, 0.0),
}
trees = mask([(0, 850), (95, 950), (190, 1005), (250, 1065), (400, 1085), (520, 1040), (640, 1045), (720, 1092), (880, 1145), (1130, 1080), (1250, 1132), (1400, 1098), (1500, 1180), (1515, 1280), (0, 1280)])

# The sky ends in every column at the first dark point.
dark = cv2.GaussianBlur(gray, (0, 0), 2) < 158
dark[:380] = False
edge = np.where(dark.any(0), dark.argmax(0), HORIZON)
sky = ys < edge[None, :]

pink = cv2.GaussianBlur(photo, (0, 0), 3).astype(int)
water = (pink[..., 2] > 125) & (pink[..., 2] - pink[..., 0] > 18)
water &= mask([(1128, 868), (1205, 780), (1290, 728), (1290, 612), (1380, 612), (1420, 690), (1920, 640), (1920, 1280), (1500, 1280), (1500, 1180), (1400, 1100), (1255, 1130), (1205, 1080), (1160, 1040), (1158, 965), (1226, 950), (1222, 880)])
water = cv2.morphologyEx(water.astype(np.uint8), cv2.MORPH_CLOSE, np.ones((25, 25))) > 0
water &= ~mask(OBJECTS["chapel"][0]) & ~trees & ~mask(OBJECTS["ship"][0])

# Depth: the ground comes nearer towards the bottom, and what stands on it has the depth of its foot.
ground = np.clip((ys - HORIZON) / (H - HORIZON), 0, 1) ** 0.8
depth = ground.copy()
# Time: blocks of the city rise one after another, the nearest first.
time = np.zeros((H, W), np.float32)
y = HORIZON - 60
while y < H:
    size = 34 + 60 * max(0.0, (y - HORIZON) / (H - HORIZON))
    x = -rng.uniform(0, size)
    while x < W:
        w = size * rng.uniform(0.7, 1.5)
        a, b, c, d = int(max(0, x)), int(min(W, x + w)), int(max(0, y)), int(min(H, y + size))
        if b > a:
            near = np.hypot(((a + b) / 2 - 760) / 1300, (d - 960) / 560)
            start = np.clip(0.08 + 0.62 * near + rng.uniform(-0.06, 0.06), 0, 0.8)
            time[c:d, a:b] = start + 0.1 * (d - ys[c:d, a:b]) / size
        x += w
    y += size
for points, foot, turn in OBJECTS.values():
    m = mask(points)
    top = min(p[1] for p in points)
    depth[m] = np.clip((foot - HORIZON) / (H - HORIZON), 0, 1) ** 0.8
    time[m] = turn + 0.17 * (foot - ys[m]) / (foot - top)
time[water] = (0.3 + 0.42 * np.clip((xs - 1130) / 800, 0, 1))[water]
time[trees] = (0.04 + 0.1 * (H - ys) / 420)[trees]
depth[trees] = 1
depth[sky] = 0
time[sky] = (0.6 + 0.38 * np.clip((HORIZON - ys) / HORIZON, 0, 1))[sky]

size = (480, 320)
soft = cv2.GaussianBlur(cv2.dilate(depth.astype(np.float32), np.ones((9, 9))), (0, 0), 9)
layers = [
    cv2.resize(water.astype(np.float32), size, interpolation=cv2.INTER_AREA),
    cv2.resize(soft, size, interpolation=cv2.INTER_AREA),
    cv2.resize(time, size, interpolation=cv2.INTER_NEAREST),
]
data = np.dstack([np.round(np.clip(v, 0, 1) * 63) * 4 for v in layers]).astype(np.uint8)
cv2.imwrite(f"{out}/hero-kyiv-podil-map.webp", data, [cv2.IMWRITE_WEBP_QUALITY, 101])

# Straight lines of the photo, at two scales: the small one keeps the far windows.
clear = cv2.createCLAHE(3, (12, 8)).apply(gray)
lines = []
for scale, least in ((1.0, 10), (1.8, 7)):
    big = cv2.resize(clear, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    found = cv2.createLineSegmentDetector(cv2.LSD_REFINE_STD, scale=1.0).detect(cv2.GaussianBlur(big, (0, 0), 0.8))[0]
    found = np.array(found).reshape(-1, 4) / scale
    lines.append(found[np.hypot(found[:, 2] - found[:, 0], found[:, 3] - found[:, 1]) > least])
lines = np.vstack(lines)
kept, used = [], set()
for line in sorted(lines.tolist(), key=lambda v: -np.hypot(v[2] - v[0], v[3] - v[1])):
    x0, y0, x1, y1 = line
    cx, cy = min(W - 1, max(0, int((x0 + x1) / 2))), min(H - 1, max(0, int((y0 + y1) / 2)))
    length, angle = np.hypot(x1 - x0, y1 - y0), round(np.degrees(np.arctan2(y1 - y0, x1 - x0)) % 180 / 20) % 9
    if sky[cy, cx] and not (700 < cx < 740):
        continue
    if water[cy, cx] and (length < 22 or rng.random() < 0.3):
        continue
    if trees[cy, cx] and length < 14:
        continue
    key = (cx // 5, cy // 5, angle)
    if any((key[0] + i, key[1] + j, angle) in used for i in (-1, 0, 1) for j in (-1, 0, 1)) and length < 40:
        continue
    used.add(key)
    kept.append(line)


def polyline(points, closed=False):
    points = points + points[:1] if closed else points
    kept.extend([[*a, *b] for a, b in zip(points, points[1:])])


# Outlines that the photo loses in the dark: the station with its tower, the hotel, the stacks and the shore.
polyline([(642, 955), (715, 935), (860, 938), (924, 1030), (886, 1046), (800, 1054), (735, 1046), (695, 1036), (656, 1032)], True)
polyline([(752, 843), (800, 843), (802, 905), (752, 905)], True)
polyline([(746, 907), (820, 907), (820, 946), (746, 946)], True)
polyline([(714, 946), (857, 946), (857, 988), (714, 988)], True)
polyline([(784, 843), (784, 782)])
polyline([(690, 1040), (690, 1085)])
polyline([(916, 1040), (916, 1132)])
polyline([(76, 735), (108, 655), (425, 648), (476, 700), (480, 890), (410, 942), (98, 946), (76, 735)])
polyline([(713, 560), (714, 415), (725, 415), (727, 560)])
polyline([(476, 680), (477, 512), (494, 512), (497, 680)])
polyline([(1120, 865), (1160, 815), (1200, 778), (1290, 733), (1440, 712)])
polyline([(1290, 690), (1500, 655), (1700, 640), (1918, 634)])
# The skyline.
previous = None
for x in range(0, W, 6):
    here = (x, int(edge[x]))
    if x > 1850 and here[1] < 460:
        continue
    if previous and abs(here[1] - previous[1]) < 70:
        kept.append([*previous, *here])
    previous = here

# Windows that light up: dark spots of the city beside its vertical lines, and rows of the hotel.
lights = [(x + rng.uniform(-1, 1), y0 - (x - 115) * 0.02, 13, 15) for x in (115, 145, 176, 205, 235, 265, 295, 324, 354) for y0 in (777, 800, 825, 850, 878, 922) if rng.random() < 0.5]
order = rng.permutation(len(kept))
smooth = cv2.GaussianBlur(gray, (0, 0), 1.5)
hotel = mask(OBJECTS["hotel"][0])
for i in order:
    x0, y0, x1, y1 = kept[i]
    if abs(x1 - x0) > 3 or not 5 < abs(y1 - y0) < 26:
        continue
    x, y = (x0 + x1) / 2 + 3, (y0 + y1) / 2
    cx, cy = int(min(W - 1, x)), int(y)
    if water[cy, cx] or trees[cy, cx] or hotel[cy, cx] or sky[cy, cx] or 700 < cx < 740 and cy < 570 or smooth[cy, cx] > 120 or cy > 1000 or cy > 780 and cx > 800:
        continue
    near = max(0.0, (y - HORIZON) / 500)
    if any(np.hypot(x - a, y - b) < 9 + 20 * near for a, b, *_ in lights):
        continue
    lights.append((x, y, 2 + 3.2 * near, 2.6 + 4.4 * near))
    if len(lights) > 460:
        break


def pack(rows, scales):
    return np.round(np.clip(np.array(rows) * scales, 0, 65535)).astype("<u2").tobytes()


with open(f"{out}/hero-kyiv-podil-lines.bin", "wb") as file:
    file.write(np.array([len(kept), len(lights)], "<u2").tobytes())
    file.write(pack(kept, [32] * 4))
    file.write(pack(lights, [32] * 4))
print(len(kept), "lines,", len(lights), "lights")

if len(sys.argv) > 3:
    view = np.full((H, W, 3), (45, 27, 15), np.uint8)
    for x0, y0, x1, y1 in kept:
        cv2.line(view, (int(x0 * 16), int(y0 * 16)), (int(x1 * 16), int(y1 * 16)), (220, 210, 201), 1, cv2.LINE_AA, 4)
    for x, y, w, h in lights:
        cv2.circle(view, (int(x), int(y)), 2, (80, 190, 255), -1)
    small = cv2.resize(data, (W, H), interpolation=cv2.INTER_NEAREST)
    cv2.imwrite(sys.argv[3], np.vstack([view, cv2.addWeighted(small, 0.75, photo, 0.25, 0)]))
