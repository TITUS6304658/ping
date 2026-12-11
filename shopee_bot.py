"""บอทกดสินค้า Shopee (Python + Playwright)

วิธีใช้:
    python shopee_bot.py login            # เปิดเบราว์เซอร์ให้ล็อกอิน Shopee เอง (ทำครั้งแรกครั้งเดียว)
    python shopee_bot.py run              # รันบอทตาม config.json
    python shopee_bot.py run -c my.json   # ใช้ไฟล์ config อื่น

บอทจะใช้โปรไฟล์เบราว์เซอร์ที่บันทึกไว้ (โฟลเดอร์ profile/) จึงไม่ต้องเก็บรหัสผ่านไว้ในโค้ด
"""

from __future__ import annotations

import argparse
import json
import sys
import time
from datetime import datetime
from pathlib import Path

from playwright.sync_api import (
    BrowserContext,
    Locator,
    Page,
    TimeoutError as PWTimeout,
    sync_playwright,
)

BASE_DIR = Path(__file__).resolve().parent
DEFAULT_PROFILE = BASE_DIR / "profile"
LOGIN_URL = "https://shopee.co.th/buyer/login"

# ข้อความปุ่มบนหน้าเว็บ (รองรับทั้งภาษาไทยและอังกฤษ)
BUY_NOW_TEXTS = ["ซื้อสินค้า", "ซื้อเลย", "Buy Now", "Buy now"]
ADD_TO_CART_TEXTS = ["เพิ่มไปยังรถเข็น", "Add To Cart", "Add to cart"]
CART_CHECKOUT_TEXTS = ["ชำระเงิน", "Check Out", "Checkout"]
PLACE_ORDER_TEXTS = ["สั่งสินค้า", "Place Order"]

DEFAULT_CONFIG = {
    "product_url": "",
    "variations": [],
    "quantity": 1,
    "start_time": None,
    "open_before_seconds": 20,
    "mode": "buy_now",
    "place_order": False,
    "payment_method": None,
    "max_duration_seconds": 120,
    "retry_interval_ms": 300,
    "headless": False,
    "profile_dir": str(DEFAULT_PROFILE),
}


def log(msg: str) -> None:
    now = datetime.now().strftime("%H:%M:%S.%f")[:-3]
    print(f"[{now}] {msg}", flush=True)


def load_config(path: Path) -> dict:
    if not path.exists():
        sys.exit(f"ไม่พบไฟล์ config: {path}\nคัดลอก config.example.json เป็น config.json แล้วแก้ไขก่อน")
    with path.open(encoding="utf-8") as f:
        user_cfg = json.load(f)
    cfg = {**DEFAULT_CONFIG, **user_cfg}
    if not cfg["product_url"]:
        sys.exit("กรุณาใส่ product_url ใน config")
    if cfg["mode"] not in ("buy_now", "add_to_cart"):
        sys.exit("mode ต้องเป็น 'buy_now' หรือ 'add_to_cart'")
    return cfg


def open_context(pw, profile_dir: str, headless: bool) -> BrowserContext:
    return pw.chromium.launch_persistent_context(
        user_data_dir=profile_dir,
        headless=headless,
        viewport={"width": 1280, "height": 900},
        locale="th-TH",
        args=["--disable-blink-features=AutomationControlled"],
    )


def first_page(ctx: BrowserContext) -> Page:
    return ctx.pages[0] if ctx.pages else ctx.new_page()


# ---------------------------------------------------------------- helpers


def find_button(page: Page, texts: list[str]) -> Locator | None:
    """หาปุ่มที่มองเห็นได้จากรายการข้อความ"""
    for text in texts:
        loc = page.get_by_role("button", name=text, exact=False)
        try:
            if loc.count() > 0:
                for i in range(loc.count()):
                    item = loc.nth(i)
                    if item.is_visible():
                        return item
        except Exception:
            pass
        # บางปุ่มของ Shopee ไม่ใช่ <button>
        loc = page.locator(f"text={text}")
        try:
            for i in range(loc.count()):
                item = loc.nth(i)
                if item.is_visible():
                    return item
        except Exception:
            pass
    return None


def wait_for_product(page: Page, timeout_ms: int = 8000) -> None:
    """รอให้หน้าสินค้าโหลดจนเห็นปุ่มซื้อ (Shopee โหลดเนื้อหาด้วย JavaScript)"""
    texts = BUY_NOW_TEXTS + ADD_TO_CART_TEXTS
    selector = ", ".join(f"button:has-text('{t}')" for t in texts)
    try:
        page.wait_for_selector(selector, timeout=timeout_ms)
    except PWTimeout:
        log("หน้าสินค้าโหลดช้า/ไม่เจอปุ่มซื้อ")


def is_disabled(loc: Locator) -> bool:
    try:
        if loc.is_disabled():
            return True
        cls = (loc.get_attribute("class") or "").lower()
        aria = loc.get_attribute("aria-disabled")
        return "disabled" in cls or aria == "true"
    except Exception:
        return True


def wait_until(target: datetime) -> None:
    """รอจนถึงเวลาเป้าหมาย (นอนยาวก่อน แล้วค่อยวนถี่ ๆ ช่วงท้าย)"""
    while True:
        remaining = (target - datetime.now()).total_seconds()
        if remaining <= 0:
            return
        if remaining > 60:
            log(f"รออีก {remaining:.0f} วินาที (ถึง {target:%H:%M:%S})")
            time.sleep(min(remaining - 30, 60))
        elif remaining > 1:
            time.sleep(remaining - 0.5 if remaining > 2 else 0.2)
        else:
            time.sleep(0.005)


def parse_start_time(value: str | None) -> datetime | None:
    if not value:
        return None
    for fmt in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d %H:%M", "%H:%M:%S", "%H:%M"):
        try:
            dt = datetime.strptime(value, fmt)
        except ValueError:
            continue
        if fmt.startswith("%H"):
            today = datetime.now()
            dt = dt.replace(year=today.year, month=today.month, day=today.day)
        return dt
    sys.exit(f"รูปแบบ start_time ไม่ถูกต้อง: {value} (ใช้ 'YYYY-MM-DD HH:MM:SS' หรือ 'HH:MM:SS')")


# ---------------------------------------------------------------- steps


def select_variations(page: Page, variations: list[str]) -> bool:
    """เลือกตัวเลือกสินค้า เช่น สี / ไซซ์ ตามข้อความที่กำหนด"""
    for name in variations:
        btn = page.locator("button.product-variation", has_text=name)
        if btn.count() == 0:
            btn = page.get_by_role("button", name=name, exact=True)
        if btn.count() == 0:
            log(f"ไม่พบตัวเลือก '{name}'")
            return False
        target = btn.first
        if is_disabled(target):
            log(f"ตัวเลือก '{name}' ยังกดไม่ได้ (หมด/ยังไม่เปิดขาย)")
            return False
        cls = target.get_attribute("class") or ""
        if "selected" not in cls:
            target.click()
    return True


def set_quantity(page: Page, qty: int) -> None:
    if qty <= 1:
        return
    inp = page.locator("input[type='text'][role='spinbutton'], div.shopee-input-quantity input").first
    try:
        inp.fill(str(qty), timeout=1500)
        inp.press("Tab")
    except PWTimeout:
        log("หา input จำนวนไม่เจอ ใช้จำนวน 1")


def try_click_buy(page: Page, cfg: dict) -> bool:
    if cfg["variations"] and not select_variations(page, cfg["variations"]):
        return False
    set_quantity(page, int(cfg["quantity"]))
    texts = BUY_NOW_TEXTS if cfg["mode"] == "buy_now" else ADD_TO_CART_TEXTS
    btn = find_button(page, texts)
    if btn is None:
        log("ยังไม่เจอปุ่มซื้อ")
        return False
    if is_disabled(btn):
        log("ปุ่มซื้อยังกดไม่ได้")
        return False
    label = (btn.text_content() or "").strip()
    btn.click()
    log(f"กดปุ่ม '{label}' แล้ว")
    return True


def go_checkout(page: Page, cfg: dict) -> None:
    """จากหน้ารถเข็น -> หน้าชำระเงิน -> (ถ้าเปิดไว้) กดสั่งสินค้า"""
    try:
        page.wait_for_url(lambda u: "/cart" in u or "/checkout" in u, timeout=8000)
    except PWTimeout:
        if cfg["mode"] == "add_to_cart":
            page.goto("https://shopee.co.th/cart")
        else:
            log("ไม่ได้ไปหน้ารถเข็น/ชำระเงิน ตรวจสอบหน้าจอเอง")
            return

    if "/cart" in page.url:
        log("อยู่หน้ารถเข็น กำลังกดชำระเงิน")
        deadline = time.time() + 10
        while time.time() < deadline:
            btn = find_button(page, CART_CHECKOUT_TEXTS)
            if btn and not is_disabled(btn):
                btn.click()
                break
            time.sleep(0.2)
        try:
            page.wait_for_url("**/checkout**", timeout=10000)
        except PWTimeout:
            log("ไปหน้า checkout ไม่ได้ (อาจต้องติ๊กเลือกสินค้าในรถเข็นเอง)")
            return

    log("อยู่หน้าชำระเงินแล้ว")
    if cfg.get("payment_method"):
        try:
            page.get_by_text(cfg["payment_method"], exact=False).first.click(timeout=3000)
            log(f"เลือกช่องทางชำระเงิน: {cfg['payment_method']}")
        except PWTimeout:
            log(f"หาช่องทางชำระเงิน '{cfg['payment_method']}' ไม่เจอ")

    if not cfg["place_order"]:
        log("place_order = false -> หยุดก่อนกด 'สั่งสินค้า' ให้ตรวจสอบแล้วกดเอง")
        return

    deadline = time.time() + 15
    while time.time() < deadline:
        btn = find_button(page, PLACE_ORDER_TEXTS)
        if btn and not is_disabled(btn):
            btn.click()
            log("กด 'สั่งสินค้า' แล้ว!")
            return
        time.sleep(0.2)
    log("หาปุ่ม 'สั่งสินค้า' ไม่เจอ")


# ---------------------------------------------------------------- commands


def cmd_login(args) -> None:
    profile = args.profile or str(DEFAULT_PROFILE)
    with sync_playwright() as pw:
        ctx = open_context(pw, profile, headless=False)
        page = first_page(ctx)
        page.goto(LOGIN_URL)
        print("\nล็อกอิน Shopee ในหน้าต่างเบราว์เซอร์ให้เรียบร้อย (รวม OTP)")
        input("เสร็จแล้วกด Enter ที่นี่เพื่อบันทึกและปิด... ")
        ctx.close()
    print(f"บันทึกการล็อกอินไว้ที่ {profile} แล้ว")


def cmd_run(args) -> None:
    cfg = load_config(Path(args.config))
    start = parse_start_time(cfg["start_time"])

    if start:
        open_at = start.timestamp() - float(cfg["open_before_seconds"])
        if time.time() < open_at:
            wait_until(datetime.fromtimestamp(open_at))

    with sync_playwright() as pw:
        ctx = open_context(pw, cfg["profile_dir"], cfg["headless"])
        page = first_page(ctx)
        log(f"เปิดหน้าสินค้า: {cfg['product_url']}")
        page.goto(cfg["product_url"], wait_until="domcontentloaded")
        wait_for_product(page)

        if "login" in page.url:
            log("ยังไม่ได้ล็อกอิน ให้รัน: python shopee_bot.py login")
            ctx.close()
            return

        if start and datetime.now() < start:
            log(f"รอถึงเวลาเปิดขาย {start:%H:%M:%S}")
            wait_until(start)
            page.reload(wait_until="domcontentloaded")
            wait_for_product(page)

        end = time.time() + float(cfg["max_duration_seconds"])
        interval = int(cfg["retry_interval_ms"]) / 1000
        attempt = 0
        success = False
        while time.time() < end:
            attempt += 1
            try:
                if try_click_buy(page, cfg):
                    success = True
                    break
            except Exception as e:  # หน้าเว็บเปลี่ยนระหว่างกด ฯลฯ
                log(f"ผิดพลาด: {e.__class__.__name__}: {e}")
            time.sleep(interval)
            if attempt % 10 == 0:
                log(f"ลองครั้งที่ {attempt} -> รีเฟรชหน้า")
                try:
                    page.reload(wait_until="domcontentloaded")
                    wait_for_product(page)
                except Exception:
                    pass

        if not success:
            log("หมดเวลา กดซื้อไม่สำเร็จ")
        else:
            go_checkout(page, cfg)

        if not cfg["headless"]:
            input("\nกด Enter เพื่อปิดเบราว์เซอร์... ")
        ctx.close()


def main() -> None:
    parser = argparse.ArgumentParser(description="บอทกดสินค้า Shopee")
    sub = parser.add_subparsers(dest="cmd", required=True)

    p_login = sub.add_parser("login", help="ล็อกอิน Shopee และบันทึกโปรไฟล์")
    p_login.add_argument("--profile", help="โฟลเดอร์โปรไฟล์เบราว์เซอร์")
    p_login.set_defaults(func=cmd_login)

    p_run = sub.add_parser("run", help="รันบอทกดสินค้า")
    p_run.add_argument("-c", "--config", default=str(BASE_DIR / "config.json"))
    p_run.set_defaults(func=cmd_run)

    args = parser.parse_args()
    args.func(args)


if __name__ == "__main__":
    main()
