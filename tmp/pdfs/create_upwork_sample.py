from pathlib import Path

from PIL import Image
from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.utils import ImageReader
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfgen import canvas


ROOT = Path(__file__).resolve().parents[2]
GALLERY = ROOT / "upwork-gallery"
OUTPUT_DIR = ROOT / "output" / "pdf"
TEMP_DIR = ROOT / "tmp" / "pdfs" / "images"
OUTPUT = OUTPUT_DIR / "business-dashboard-project-sample.pdf"

PAGE_W, PAGE_H = A4
NAVY = colors.HexColor("#172554")
BLUE = colors.HexColor("#1E3A8A")
GREEN = colors.HexColor("#10B981")
INK = colors.HexColor("#0F172A")
MUTED = colors.HexColor("#64748B")
LIGHT = colors.HexColor("#F1F5F9")
WHITE = colors.white


def register_fonts() -> tuple[str, str]:
    regular = Path("C:/Windows/Fonts/arial.ttf")
    bold = Path("C:/Windows/Fonts/arialbd.ttf")
    if regular.exists() and bold.exists():
        pdfmetrics.registerFont(TTFont("PortfolioRegular", str(regular)))
        pdfmetrics.registerFont(TTFont("PortfolioBold", str(bold)))
        return "PortfolioRegular", "PortfolioBold"
    return "Helvetica", "Helvetica-Bold"


REGULAR, BOLD = register_fonts()


def prepare_image(name: str, quality: int = 82) -> Path:
    source = GALLERY / name
    destination = TEMP_DIR / source.with_suffix(".jpg").name
    TEMP_DIR.mkdir(parents=True, exist_ok=True)
    with Image.open(source) as image:
        image = image.convert("RGB")
        image.thumbnail((1250, 900), Image.Resampling.LANCZOS)
        image.save(destination, "JPEG", quality=quality, optimize=True, progressive=True)
    return destination


def header(pdf: canvas.Canvas, title: str, page: int) -> None:
    pdf.setFillColor(NAVY)
    pdf.rect(0, PAGE_H - 52, PAGE_W, 52, fill=1, stroke=0)
    pdf.setFillColor(WHITE)
    pdf.setFont(BOLD, 14)
    pdf.drawString(36, PAGE_H - 33, title)
    pdf.setFont(REGULAR, 8)
    pdf.drawRightString(PAGE_W - 36, PAGE_H - 32, f"PROJECT SAMPLE  |  {page}/3")


def footer(pdf: canvas.Canvas) -> None:
    pdf.setStrokeColor(colors.HexColor("#CBD5E1"))
    pdf.line(36, 32, PAGE_W - 36, 32)
    pdf.setFillColor(MUTED)
    pdf.setFont(REGULAR, 8)
    pdf.drawString(36, 19, "Custom PHP 8 + MySQL business intelligence solution")
    pdf.drawRightString(PAGE_W - 36, 19, "Responsive | Secure | Maintainable")


def draw_image_card(
    pdf: canvas.Canvas,
    image_path: Path,
    x: float,
    y: float,
    width: float,
    height: float,
) -> None:
    pdf.setFillColor(colors.HexColor("#DDE4EE"))
    pdf.roundRect(x + 4, y - 5, width, height, 6, fill=1, stroke=0)
    pdf.setFillColor(WHITE)
    pdf.roundRect(x, y, width, height, 6, fill=1, stroke=0)

    with Image.open(image_path) as image:
        ratio = min((width - 8) / image.width, (height - 8) / image.height)
        draw_w = image.width * ratio
        draw_h = image.height * ratio

    pdf.drawImage(
        ImageReader(str(image_path)),
        x + (width - draw_w) / 2,
        y + (height - draw_h) / 2,
        draw_w,
        draw_h,
        preserveAspectRatio=True,
        mask="auto",
    )


def feature(pdf: canvas.Canvas, x: float, y: float, title: str, detail: str) -> None:
    pdf.setFillColor(GREEN)
    pdf.circle(x + 5, y + 4, 4, fill=1, stroke=0)
    pdf.setFillColor(INK)
    pdf.setFont(BOLD, 10)
    pdf.drawString(x + 16, y, title)
    pdf.setFillColor(MUTED)
    pdf.setFont(REGULAR, 8.5)
    pdf.drawString(x + 16, y - 13, detail)


def build_pdf() -> None:
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)
    dashboard = prepare_image("01-dashboard-overview.png")
    customers = prepare_image("02-customer-management.png")
    invoices = prepare_image("03-invoice-management.png")
    reports = prepare_image("04-sales-report.png")
    charts = prepare_image("05-dashboard-charts.png")
    mobile = prepare_image("06-mobile-dashboard.png")

    pdf = canvas.Canvas(str(OUTPUT), pagesize=A4, pageCompression=1)
    pdf.setTitle("Business Revenue and Sales Intelligence Dashboard")
    pdf.setAuthor("Professional PHP and MySQL Development")

    # Page 1: overview
    pdf.setFillColor(NAVY)
    pdf.rect(0, 0, PAGE_W, PAGE_H, fill=1, stroke=0)
    pdf.setFillColor(GREEN)
    pdf.roundRect(36, PAGE_H - 88, 46, 46, 8, fill=1, stroke=0)
    pdf.setFillColor(NAVY)
    pdf.setFont(BOLD, 17)
    pdf.drawCentredString(59, PAGE_H - 71, "BI")

    pdf.setFillColor(WHITE)
    pdf.setFont(BOLD, 26)
    pdf.drawString(36, PAGE_H - 135, "Business Revenue & Sales")
    pdf.drawString(36, PAGE_H - 168, "Intelligence Dashboard")
    pdf.setFillColor(colors.HexColor("#CBD5E1"))
    pdf.setFont(REGULAR, 12)
    pdf.drawString(36, PAGE_H - 195, "A secure, responsive PHP 8 and MySQL business management platform.")

    draw_image_card(pdf, dashboard, 36, 210, PAGE_W - 72, 360)

    pdf.setFillColor(WHITE)
    pdf.setFont(BOLD, 10)
    pdf.drawString(36, 174, "DELIVERABLE HIGHLIGHTS")
    pdf.setFillColor(colors.HexColor("#CBD5E1"))
    pdf.setFont(REGULAR, 9)
    pdf.drawString(36, 155, "Real-time KPIs  |  Revenue analytics  |  Role-based access  |  Mobile-ready UI")
    pdf.setFont(REGULAR, 8)
    pdf.drawRightString(PAGE_W - 36, 28, "Project Portfolio Sample  |  Page 1 of 3")
    pdf.showPage()

    # Page 2: modules
    header(pdf, "Business Management Modules", 2)
    pdf.setFillColor(INK)
    pdf.setFont(BOLD, 20)
    pdf.drawString(36, PAGE_H - 88, "End-to-end operational workflow")
    pdf.setFillColor(MUTED)
    pdf.setFont(REGULAR, 10)
    pdf.drawString(36, PAGE_H - 108, "Manage customers, products, orders, invoices, payments and expenses in one system.")

    draw_image_card(pdf, customers, 36, 410, 252, 260)
    draw_image_card(pdf, invoices, 307, 410, 252, 260)

    feature(pdf, 38, 370, "Customer management", "Search, filter, create, edit and review history.")
    feature(pdf, 307, 370, "Invoice management", "Track paid, unpaid, partial and overdue balances.")
    feature(pdf, 38, 320, "Order processing", "Multiple products, stock checks, taxes and discounts.")
    feature(pdf, 307, 320, "Payment tracking", "Transactional updates with balance validation.")
    feature(pdf, 38, 270, "Product inventory", "Profit margins, stock value and low-stock alerts.")
    feature(pdf, 307, 270, "Expense management", "Category summaries and monthly expense analysis.")

    pdf.setFillColor(LIGHT)
    pdf.roundRect(36, 80, PAGE_W - 72, 130, 8, fill=1, stroke=0)
    pdf.setFillColor(BLUE)
    pdf.setFont(BOLD, 13)
    pdf.drawString(54, 180, "Built for reliable daily use")
    pdf.setFillColor(INK)
    pdf.setFont(REGULAR, 9.5)
    pdf.drawString(54, 155, "Prepared PDO statements, database transactions and validation protect business data.")
    pdf.drawString(54, 134, "Reusable layouts and helpers keep the codebase maintainable as features grow.")
    pdf.drawString(54, 113, "CSV export, printable invoices and audit logs support real operational workflows.")
    footer(pdf)
    pdf.showPage()

    # Page 3: analytics and quality
    header(pdf, "Analytics, Security & Responsive Design", 3)
    pdf.setFillColor(INK)
    pdf.setFont(BOLD, 20)
    pdf.drawString(36, PAGE_H - 88, "Decision-ready reporting")
    pdf.setFillColor(MUTED)
    pdf.setFont(REGULAR, 10)
    pdf.drawString(36, PAGE_H - 108, "Interactive dashboards and reports turn business data into actionable insight.")

    draw_image_card(pdf, reports, 36, 466, 252, 210)
    draw_image_card(pdf, charts, 307, 466, 252, 210)
    draw_image_card(pdf, mobile, 36, 164, 180, 260)

    pdf.setFillColor(INK)
    pdf.setFont(BOLD, 13)
    pdf.drawString(244, 400, "Professional engineering")
    feature(pdf, 244, 370, "Secure authentication", "Bcrypt passwords and hardened PHP sessions.")
    feature(pdf, 244, 325, "Role-based permissions", "Admin, Manager and Sales Agent access.")
    feature(pdf, 244, 280, "Application security", "CSRF protection, escaping and prepared SQL.")
    feature(pdf, 244, 235, "Responsive interface", "Desktop, tablet and mobile layouts.")
    feature(pdf, 244, 190, "Business reporting", "Sales, profit, aging, products and expenses.")

    pdf.setFillColor(BLUE)
    pdf.roundRect(36, 80, PAGE_W - 72, 54, 7, fill=1, stroke=0)
    pdf.setFillColor(WHITE)
    pdf.setFont(BOLD, 11)
    pdf.drawString(54, 111, "TECH STACK")
    pdf.setFont(REGULAR, 9)
    pdf.drawString(54, 93, "PHP 8  |  MySQL 8  |  PDO  |  HTML5  |  CSS3  |  Vanilla JavaScript  |  Chart.js")
    footer(pdf)
    pdf.save()


if __name__ == "__main__":
    build_pdf()
    print(OUTPUT)
