import sys
from PIL import Image, ImageDraw, ImageFont

src, out = sys.argv[1], sys.argv[2]
RED, AMBER, DARK, WHITE = (200, 30, 22), (255, 176, 0), (24, 24, 27), (255, 255, 255)
F = 'C:/Windows/Fonts/'
def font(name, size): return ImageFont.truetype(F + name, size)

base = Image.open(src).convert('RGB')
if base.size != (800, 800):  # ảnh 1440px cùng bố cục -> đưa về 800px
    base = base.resize((800, 800), Image.LANCZOS)
W, H = base.size
S = 3  # supersample for clean edges
im = base.resize((W * S, H * S), Image.LANCZOS)
d = ImageDraw.Draw(im)
def R(*v): return [int(x * S) for x in v]

def fit(text, name, size, maxw):
    while size > 10:
        f = font(name, size * S)
        if d.textlength(text, font=f) <= maxw * S: return f
        size -= 1
    return font(name, 10 * S)

def center(text, f, cx, cy, fill):
    d.text((cx * S, cy * S), text, font=f, fill=fill, anchor='mm')

# ---- Header 0..78: logo (left, white) + red banner (right)
d.rectangle(R(0, 0, W, 78), fill=WHITE)
d.polygon([(250*S, 0), (W*S, 0), (W*S, 78*S), (226*S, 78*S)], fill=RED)

def mark(cx, cy, r):
    k = r / 110.0
    P = lambda x, y: ((cx + x * k) * S, (cy + y * k) * S)
    d.polygon([P(110, 0), P(55, 95.3), P(-55, 95.3), P(-110, 0), P(-55, -95.3), P(55, -95.3)], fill=(200, 30, 20))
    # V with stripes: draw stripes into a mask clipped by V polygon
    m = Image.new('L', im.size, 0); md = ImageDraw.Draw(m)
    md.polygon([P(-60, -55), P(-28, -55), P(0, 20), P(28, -55), P(60, -55), P(14, 62), P(-14, 62)], fill=255)
    st = Image.new('L', im.size, 0); sd = ImageDraw.Draw(st)
    for y in (-55, -34.7, -14.4, 5.9, 26.2, 46.5):
        sd.rectangle([P(-70, y), P(70, y + 15.5)], fill=255)
    from PIL import ImageChops
    im.paste(AMBER, mask=ImageChops.multiply(m, st))

mark(48, 39, 36)
d.text((94 * S, 21 * S), 'V3DP', font=font('arialbd.ttf', 34 * S), fill=(200, 30, 20))
d.text((96 * S, 58 * S), 'NHÔM ĐỊNH HÌNH', font=font('segoeuib.ttf', 12 * S), fill=(40, 40, 40))
center('Nhôm định hình & phụ kiện', fit('Nhôm định hình & phụ kiện', 'segoeuib.ttf', 36, 500), 520, 37, WHITE)

# ---- amber line, dark band, red stripe
d.rectangle(R(0, 78, W, 88), fill=AMBER)
d.rectangle(R(0, 88, W, 268), fill=DARK)
d.rectangle(R(0, 268, W, 275), fill=RED)

h1 = 'ĐỦ QUY CÁCH · GIA CÔNG THEO YÊU CẦU'
center(h1, fit(h1, 'segoeuib.ttf', 46, 730), 400, 146, AMBER)
h2 = 'Hệ 20 tiêu chuẩn châu Âu'
f2 = font('segoeui.ttf', 30 * S)
center(h2, f2, 400, 214, WHITE)
tw = d.textlength(h2, font=f2) / S
for x0, x1 in ((400 - tw/2 - 150, 400 - tw/2 - 30), (400 + tw/2 + 30, 400 + tw/2 + 150)):
    d.rectangle(R(x0, 213, x1, 215), fill=WHITE)
    d.rectangle(R(x0 + 50, 219, x1 - 20, 220), fill=AMBER)

# ---- bottom spec line
d.rectangle(R(0, 692, W, H), fill=WHITE)
spec = sys.argv[3] if len(sys.argv) > 3 else 'Mã: 2020 (EU)    Thành dày: 1,5 mm    Trọng lượng: 0,47 kg/m'
center(spec, fit(spec, 'segoeui.ttf', 28, 740), 400, 726, (20, 20, 20))
d.rectangle(R(330, 770, 470, 773), fill=RED)

im.resize((W, H), Image.LANCZOS).save(out, quality=92)
print('saved', out)
