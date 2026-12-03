"""Ảnh sản phẩm "Nhôm định hình 2040" thương hiệu V3DP.

Nguồn: 4 ảnh chụp màn hình nhà cung cấp (2040-*-goc.jpg, 1170x1932). Lấy vùng bản vẽ + ảnh thanh,
dựng lại phần đầu/dải chữ/thông số bằng tiếng Việt.
Ra: 2040-*-v3dp.png (800x800, mỗi mã một ảnh) và cover-2040.png (1200x1200, lưới 2x2).

Chạy trong thư mục design/:  python brand-2040.py
"""
from PIL import Image, ImageDraw, ImageFont, ImageChops

RED, AMBER, DARK, WHITE, INK = (200, 30, 22), (255, 176, 0), (24, 24, 27), (255, 255, 255), (30, 30, 30)
F = 'C:/Windows/Fonts/'
S = 2  # vẽ gấp đôi rồi thu nhỏ

# [ảnh nguồn, file ra, tên mã, dòng thông số]
CODES = [
    ('2040-bac-goc.jpg', '2040-bac-v3dp.png', '2040 bạc', 'Mã: 2040 bạc (EU)    Thành dày: 1,5 mm    Trọng lượng: 0,80 kg/m'),
    ('2040-den-goc.jpg', '2040-den-v3dp.png', '2040 đen', 'Mã: 2040 đen (EU)    Thành dày: 1,5 mm    Trọng lượng: 0,81 kg/m'),
    ('2040v-bac-goc.jpg', '2040v-bac-v3dp.png', '2040 rãnh V bạc', 'Mã: 2040 rãnh V bạc    Thành dày: 1,8 mm    Trọng lượng: 0,83 kg/m'),
    ('2040v-den-goc.jpg', '2040v-den-v3dp.png', '2040 rãnh V đen', 'Mã: 2040 rãnh V đen    Thành dày: 1,8 mm    Trọng lượng: 0,84 kg/m'),
]
CONTENT = (101, 600, 1068, 1090)  # bản vẽ + ảnh thanh trong ảnh nguồn
PHOTO_X = [692, 692, 630, 652]   # mép trái ảnh thanh trong từng ảnh nguồn (bỏ phần bản vẽ)


class Canvas:
    def __init__(self, w, h):
        self.im = Image.new('RGB', (w * S, h * S), WHITE)
        self.d = ImageDraw.Draw(self.im)
        self.w, self.h = w, h

    def R(self, *v):
        return [int(x * S) for x in v]

    def font(self, name, size):
        return ImageFont.truetype(F + name, int(size * S))

    def fit(self, text, name, size, maxw):
        while size > 10:
            f = self.font(name, size)
            if self.d.textlength(text, font=f) <= maxw * S:
                return f
            size -= 1
        return self.font(name, 10)

    def center(self, text, f, cx, cy, fill):
        self.d.text((cx * S, cy * S), text, font=f, fill=fill, anchor='mm')

    def mark(self, cx, cy, r):
        """Logo V3DP: lục giác đỏ, chữ V sọc vàng."""
        k = r / 110.0

        def P(x, y):
            return ((cx + x * k) * S, (cy + y * k) * S)

        self.d.polygon([P(110, 0), P(55, 95.3), P(-55, 95.3), P(-110, 0), P(-55, -95.3), P(55, -95.3)], fill=RED)
        m = Image.new('L', self.im.size, 0)
        ImageDraw.Draw(m).polygon([P(-60, -55), P(-28, -55), P(0, 20), P(28, -55), P(60, -55), P(14, 62), P(-14, 62)], fill=255)
        st = Image.new('L', self.im.size, 0)
        sd = ImageDraw.Draw(st)
        for y in (-55, -34.7, -14.4, 5.9, 26.2, 46.5):
            sd.rectangle([P(-70, y), P(70, y + 15.5)], fill=255)
        self.im.paste(AMBER, mask=ImageChops.multiply(m, st))

    def header(self, k, h1, h2):
        """Đầu trang + dải đen; k = tỉ lệ so với khổ 800. Trả về y đáy dải."""
        d, R, W = self.d, self.R, self.w
        d.polygon([(250 * k * S, 0), (W * S, 0), (W * S, 78 * k * S), (226 * k * S, 78 * k * S)], fill=RED)
        self.mark(48 * k, 39 * k, 36 * k)
        d.text((94 * k * S, 21 * k * S), 'V3DP', font=self.font('arialbd.ttf', 34 * k), fill=RED)
        d.text((96 * k * S, 58 * k * S), 'NHÔM ĐỊNH HÌNH', font=self.font('segoeuib.ttf', 12 * k), fill=(40, 40, 40))
        t = 'Nhôm định hình & phụ kiện'
        self.center(t, self.fit(t, 'segoeuib.ttf', 36 * k, 500 * k), 520 * k, 37 * k, WHITE)
        d.rectangle(R(0, 78 * k, W, 88 * k), fill=AMBER)
        d.rectangle(R(0, 88 * k, W, 268 * k), fill=DARK)
        d.rectangle(R(0, 268 * k, W, 275 * k), fill=RED)
        self.center(h1, self.fit(h1, 'segoeuib.ttf', 46 * k, 730 * k), 400 * k, 146 * k, AMBER)
        f2 = self.font('segoeui.ttf', 30 * k)
        self.center(h2, f2, 400 * k, 214 * k, WHITE)
        tw = d.textlength(h2, font=f2) / S
        for x0, x1 in ((400 * k - tw / 2 - 150 * k, 400 * k - tw / 2 - 30 * k), (400 * k + tw / 2 + 30 * k, 400 * k + tw / 2 + 150 * k)):
            d.rectangle(R(x0, 213 * k, x1, 215 * k), fill=WHITE)
            d.rectangle(R(x0 + 50 * k, 219 * k, x1 - 20 * k, 220 * k), fill=AMBER)
        return 275 * k

    def save(self, out):
        self.im.resize((self.w, self.h), Image.LANCZOS).save(out)
        print('saved', out)


# ---- 4 ảnh mặt cắt, 800x800
for src, out, label, spec in CODES:
    c = Canvas(800, 800)
    c.header(1, 'ĐỦ QUY CÁCH · GIA CÔNG THEO YÊU CẦU', 'Hệ 20 tiêu chuẩn châu Âu')
    body = Image.open(src).convert('RGB').crop(CONTENT)
    body = body.resize((800 * S, int(body.height * 800 / body.width) * S), Image.LANCZOS)
    c.im.paste(body, (0, int(290 * S)))
    c.center(spec, c.fit(spec, 'segoeui.ttf', 28, 740), 400, 726, (20, 20, 20))
    c.d.rectangle(c.R(330, 770, 470, 773), fill=RED)
    c.save(out)

# ---- Ảnh đại diện 1200x1200: lưới 2x2 ảnh thanh
c = Canvas(1200, 1200)
top = c.header(1.5, 'ĐỦ MÃ · CẮT THEO MM · GIAO NHANH', 'Hệ 20 tiêu chuẩn châu Âu — 2040') + 18
GAP = 18
cw = (1200 - 3 * GAP) / 2
ch = (1200 - top - 2 * GAP) / 2
fl = c.font('segoeuib.ttf', 34)
for i, (src, _, label, _) in enumerate(CODES):
    x0 = GAP + (i % 2) * (cw + GAP)
    y0 = top + (i // 2) * (ch + GAP)
    p = Image.open(src).convert('RGB').crop((PHOTO_X[i], 600, 1068, 1080))
    sc = ch * 1.18 / p.height * S
    p = p.resize((int(p.width * sc), int(p.height * sc)), Image.LANCZOS)
    cell = Image.new('RGB', (int(cw * S), int(ch * S)), WHITE)
    cell.paste(p, (cell.width - p.width, (cell.height - p.height) // 2 - int(20 * S)))
    c.im.paste(cell, (int(x0 * S), int(y0 * S)))
    c.d.rectangle(c.R(x0, y0, x0 + cw, y0 + ch), outline=(150, 150, 150), width=2 * S)
    lw = c.d.textlength(label, font=fl) / S
    c.d.rounded_rectangle(c.R(x0 + 16, y0 + ch - 66, x0 + 16 + lw + 36, y0 + ch - 16), radius=10 * S, fill=AMBER)
    c.d.text(((x0 + 34) * S, (y0 + ch - 41) * S), label, font=fl, fill=INK, anchor='lm')
c.save('cover-2040.png')
