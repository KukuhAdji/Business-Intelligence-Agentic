from __future__ import annotations

from datetime import datetime
from pathlib import Path
import re
from typing import Any
from xml.sax.saxutils import escape as xml_escape

from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import mm
from reportlab.platypus import Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle

from app.config import get_settings


def generate_po_pdf(order: dict[str, Any], supplier: dict[str, Any]) -> str:
    """Generate an official BRISE Purchase Order PDF and return its Laravel public-disk relative path."""
    settings = get_settings()
    po_dir = settings.resolved_po_dir()
    po_code = str(order["po_code"])
    safe_po_code = re.sub(r"[^A-Za-z0-9._-]+", "_", po_code).strip("_") or "PO"
    filename = f"{safe_po_code}.pdf"
    pdf_path: Path = po_dir / filename

    doc = SimpleDocTemplate(
        str(pdf_path),
        pagesize=A4,
        leftMargin=18 * mm,
        rightMargin=18 * mm,
        topMargin=18 * mm,
        bottomMargin=18 * mm,
    )

    styles = getSampleStyleSheet()
    title_style = ParagraphStyle(
        "BriseTitle",
        parent=styles["Heading1"],
        fontSize=18,
        textColor=colors.HexColor("#241A15"),
        spaceAfter=4,
    )
    eyebrow_style = ParagraphStyle(
        "BriseEyebrow",
        parent=styles["Normal"],
        fontSize=8.5,
        textColor=colors.HexColor("#6B1D23"),
        spaceAfter=2,
    )
    body_style = ParagraphStyle(
        "BriseBody",
        parent=styles["Normal"],
        fontSize=9.5,
        leading=13.5,
        textColor=colors.HexColor("#241A15"),
    )
    muted_style = ParagraphStyle(
        "BriseMuted",
        parent=styles["Normal"],
        fontSize=8.5,
        leading=12,
        textColor=colors.HexColor("#6E6259"),
    )

    story: list[Any] = [
        Paragraph("PURCHASE ORDER RESMI · BRISE-AGENT BI", eyebrow_style),
        Paragraph("BRISE Coffee &amp; Eatery Jember", title_style),
        Paragraph("Jl. Kalimantan, Jember, Jawa Timur · operasional@brise-jember.id", muted_style),
        Spacer(1, 8 * mm),
    ]

    sup_name = xml_escape(str(supplier.get("name") or "-"))
    sup_pic = xml_escape(str(supplier.get("contact_name") or "-"))
    sup_wa = xml_escape(str(supplier.get("whatsapp_number") or supplier.get("phone") or "-"))
    sup_email = xml_escape(str(supplier.get("email") or "-"))
    safe_po_label = xml_escape(po_code)
    delivery_label = xml_escape(str(order.get("expected_delivery_date") or "-"))
    status_label = xml_escape(str(order.get("status", "sent_by_ai")).upper())

    meta_table = Table(
        [
            [
                Paragraph(
                    f"<b>Pemasok Tujuan:</b><br/>{sup_name}<br/>"
                    f"PIC: {sup_pic}<br/>"
                    f"WA: {sup_wa}<br/>"
                    f"Email: {sup_email}",
                    body_style,
                ),
                Paragraph(
                    f"<b>Nomor PO:</b> {safe_po_label}<br/>"
                    f"<b>Tanggal Terbit:</b> {datetime.now().strftime('%d %b %Y %H:%M WIB')}<br/>"
                    f"<b>Target Pengiriman:</b> {delivery_label}<br/>"
                    f"<b>Status:</b> {status_label}",
                    body_style,
                ),
            ]
        ],
        colWidths=[88 * mm, 84 * mm],
    )
    meta_table.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, -1), colors.HexColor("#FAF7F1")),
                ("BOX", (0, 0), (-1, -1), 0.75, colors.HexColor("#D8C8B0")),
                ("INNERGRID", (0, 0), (-1, -1), 0.5, colors.HexColor("#E8E0D2")),
                ("VALIGN", (0, 0), (-1, -1), "TOP"),
                ("TOPPADDING", (0, 0), (-1, -1), 8),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 8),
                ("LEFTPADDING", (0, 0), (-1, -1), 8),
                ("RIGHTPADDING", (0, 0), (-1, -1), 8),
            ]
        )
    )
    story.append(meta_table)
    story.append(Spacer(1, 6 * mm))

    rows: list[list[Any]] = [["SKU", "Nama Bahan Baku", "Kuantitas", "Harga Satuan", "Subtotal"]]
    items = order.get("items") or []
    for item in items:
        qty = float(item.get("quantity", 0))
        unit = str(item.get("unit", ""))
        unit_cost = int(item.get("unit_cost_idr", 0))
        subtotal = int(item.get("subtotal_idr", round(qty * unit_cost)))
        rows.append([
            str(item.get("ingredient_sku", "-")),
            str(item.get("ingredient_name", "-")),
            f"{qty:,.0f} {unit}".replace(",", "."),
            f"Rp {unit_cost:,.0f}".replace(",", "."),
            f"Rp {subtotal:,.0f}".replace(",", "."),
        ])

    total_idr = int(order.get("total_idr", 0))
    rows.append(["", "", "", "TOTAL PO", f"Rp {total_idr:,.0f}".replace(",", ".")])

    item_table = Table(rows, colWidths=[26 * mm, 58 * mm, 28 * mm, 28 * mm, 32 * mm])
    item_table.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#241A15")),
                ("TEXTCOLOR", (0, 0), (-1, 0), colors.HexColor("#F6F1E7")),
                ("FONTNAME", (0, 0), (-1, 0), "Helvetica-Bold"),
                ("FONTSIZE", (0, 0), (-1, -1), 8.5),
                ("ALIGN", (2, 1), (-1, -1), "RIGHT"),
                ("GRID", (0, 0), (-1, -2), 0.5, colors.HexColor("#D8C8B0")),
                ("LINEABOVE", (0, -1), (-1, -1), 1.0, colors.HexColor("#6B1D23")),
                ("BACKGROUND", (0, -1), (-1, -1), colors.HexColor("#EFE7D8")),
                ("FONTNAME", (0, -1), (-1, -1), "Helvetica-Bold"),
                ("TOPPADDING", (0, 0), (-1, -1), 6),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 6),
            ]
        )
    )
    story.append(item_table)
    story.append(Spacer(1, 6 * mm))

    if order.get("notes"):
        story.append(Paragraph(f"<b>Catatan Pengiriman:</b> {xml_escape(str(order['notes']))}", body_style))
        story.append(Spacer(1, 4 * mm))

    story.append(
        Paragraph(
            "Dokumen ini diterbitkan secara otomatis oleh BRISE-Agent BI berdasarkan analisa proyeksi N-HiTS 30 hari dan otorisasi operasional BRISE Coffee &amp; Eatery Jember.",
            muted_style,
        )
    )

    doc.build(story)
    return f"po-documents/{filename}"
