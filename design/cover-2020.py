"""Ảnh đại diện sản phẩm "Nhôm định hình 2020" (1200x1200): đầu V3DP, dải đen, lưới 2x2 bốn mã.

Chạy: python cover-2020.py cover-2020.png  (trong thư mục design/, dùng ảnh *-goc.webp làm nguồn)
"""
import sys
from PIL import Image, ImageDraw, ImageFont, ImageChops

OUT = sys.argv[1] if len(sys.argv) > 1 else 'cover-2020.png'
RED, AMBER, DARK, WHITE, INK = (200, 30, 22), (255, 176, 0), (24, 24, 27), (255, 255, 255), (30, 30, 30)
F = 'C:/Windows/Fonts/'
W = H = 1200
S = 2  # vẽ gấp đôi rồi thu nhỏ cho mịn


def font(name, size):
    return ImageFont.truetype(F + name, int(size * S))


im = Image.new('RGB', (W * S, H * S), WHITE)
d = ImageDraw.Draw(im)


def R(*v):
    return [int(x * S) for x in v]


def fit(text, name, size, maxw):
    while size > 10:
        f = font(name, size)
        if d.textlength(text, font=f) <= maxw * S:
            return f
        size -= 1
    return font(name, 10)


def center(text, f, cx, cy, fill):
    d.text((cx * S, cy * S), text, font=f, fill=fill, anchor='mm')


def mark(cx, cy, r):
    """Logo V3DP: lục giác đỏ, chữ V sọc vàng."""
    k = r / 110.0

    def P(x, y):
        return ((cx + x * k) * S, (cy + y * k) * S)

    d.polygon([P(110, 0), P(55, 95.3), P(-55, 95.3), P(-110, 0), P(-55, -95.3), P(55, -95.3)], fill=RED)
    m = Image.new('L', im.size, 0)
    ImageDraw.Draw(m).polygon([P(-60, -55), P(-28, -55), P(0, 20), P(28, -55), P(60, -55), P(14, 62), P(-14, 62)], fill=255)
    st = Image.new('L', im.size, 0)
    sd = ImageDraw.Draw(st)
    for y in (-55, -34.7, -14.4, 5.9, 26.2, 46.5):
        sd.rectangle([P(-70, y), P(70, y + 15.5)], fill=255)
    im.paste(AMBER, mask=ImageChops.multiply(m, st))


# ---- Đầu trang: logo trái, băng đỏ phải
d.rectangle(R(0, 0, W, 140), fill=WHITE)
d.polygon([(390 * S, 0), (W * S, 0), (W * S, 140 * S), (350 * S, 140 * S)], fill=RED)
mark(72, 70, 56)
d.text((142 * S, 30 * S), 'V3DP', font=font('arialbd.ttf', 56), fill=RED)
d.text((145 * S, 94 * S), 'NHÔM ĐỊNH HÌNH', font=font('segoeuib.ttf', 19), fill=(40, 40, 40))
t = 'Nhôm định hình & phụ kiện'
center(t, fit(t, 'segoeuib.ttf', 58, 720), 790, 68, WHITE)

# ---- Dải đen
d.rectangle(R(0, 140, W, 154), fill=AMBER)
d.rectangle(R(0, 154, W, 400), fill=DARK)
d.rectangle(R(0, 400, W, 410), fill=RED)
h1 = 'ĐỦ MÃ · CẮT THEO MM · GIAO NHANH'
center(h1, fit(h1, 'segoeuib.ttf', 72, 1100), 600, 240, AMBER)
h2 = 'Hệ 20 tiêu chuẩn châu Âu'
f2 = font('segoeui.ttf', 46)
center(h2, f2, 600, 335, WHITE)
tw = d.textlength(h2, font=f2) / S
for x0, x1 in ((600 - tw / 2 - 210, 600 - tw / 2 - 40), (600 + tw / 2 + 40, 600 + tw / 2 + 210)):
    d.rectangle(R(x0, 333, x1, 336), fill=WHITE)
    d.rectangle(R(x0 + 70, 343, x1 - 30, 345), fill=AMBER)

# ---- Lưới 2x2: [ảnh nguồn, tên mã]
cells = [
    ('2020-goc.webp', '2020 bạc'),
    ('2020-den-goc.webp', '2020 đen'),
    ('2020v-bac-goc.webp', '2020 rãnh V bạc'),
    ('2020v-den-goc.webp', '2020 rãnh V đen'),
]
GAP, TOP = 18, 428
cw = (W - 3 * GAP) / 2
ch = (H - TOP - 2 * GAP) / 2
fl = font('segoeuib.ttf', 34)
for i, (src, label) in enumerate(cells):
    x0 = GAP + (i % 2) * (cw + GAP)
    y0 = TOP + (i // 2) * (ch + GAP)
    # Ảnh thanh nhôm (nền trắng) trong ảnh nguồn 800px: vùng x 380..800, y 280..690.
    p = Image.open(src).convert('RGB').resize((800, 800), Image.LANCZOS).crop((380, 280, 800, 690))
    sc = 1.22 * S
    p = p.resize((int(p.width * sc), int(p.height * sc)), Image.LANCZOS)
    cell = Image.new('RGB', (int(cw * S), int(ch * S)), WHITE)
    cell.paste(p, (cell.width - p.width + int(10 * S), (cell.height - p.height) // 2 - int((14 if i < 2 else 58) * S)))
    im.paste(cell, (int(x0 * S), int(y0 * S)))
    d.rectangle(R(x0, y0, x0 + cw, y0 + ch), outline=(150, 150, 150), width=2 * S)
    # Nhãn mã: chip vàng góc dưới trái
    lw = d.textlength(label, font=fl) / S
    d.rounded_rectangle(R(x0 + 16, y0 + ch - 66, x0 + 16 + lw + 36, y0 + ch - 16), radius=10 * S, fill=AMBER)
    d.text(((x0 + 34) * S, (y0 + ch - 41) * S), label, font=fl, fill=INK, anchor='lm')

im.resize((W, H), Image.LANCZOS).save(OUT)
print('saved', OUT)
