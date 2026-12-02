"""แปลงไฟล์ Excel รายชื่อนักศึกษา -> students.js

วิธีใช้:  pip install openpyxl
          python tools/xlsx_to_students.py รายชื่อ.xlsx

ไฟล์ Excel ต้องไม่ถูกล็อก/เข้ารหัส (ถ้าเปิดจากมือถือแล้วมีการป้องกัน ให้ Save As ใหม่จากคอมพิวเตอร์)
สคริปต์จะหาแถวหัวตารางที่มีคำว่า "ชื่อ" เองในทุกชีต
  - คอลัมน์ห้อง: หัวที่มีคำว่า ห้อง / กลุ่มเรียน / ชั้น / class
    ถ้าไม่มี จะใช้ชื่อชีต หรือข้อความแบบ SIT.1/2 ที่อยู่เหนือหัวตาราง
  - คอลัมน์รหัส: หัวที่มีคำว่า รหัส / เลขประจำตัว / id
  - ชื่อ: คอลัมน์ "ชื่อ-สกุล" หรือรวม คำนำหน้า + ชื่อ + นามสกุล
"""
import json
import re
import sys
from pathlib import Path

import openpyxl

ROOM_RE = re.compile(r"\b([A-Z]{3}\.\s?[12]/\d)\b")
OUT = Path(__file__).resolve().parent.parent / "students.js"


def norm_room(s):
    m = ROOM_RE.search(str(s or "").upper())
    return m.group(1).replace(" ", "") if m else None


def find(headers, *keys):
    for i, h in enumerate(headers):
        if any(k in h for k in keys):
            return i
    return None


def main(path):
    wb = openpyxl.load_workbook(path, data_only=True, read_only=True)
    out = {}
    for ws in wb.worksheets:
        rows = [[("" if c is None else str(c).strip()) for c in r] for r in ws.iter_rows(values_only=True)]
        keys = ("ชื่อ", "สกุล", "รหัส", "ห้อง", "ที่", "คำนำหน้า", "ชั้น")
        score = [sum(any(k in c for k in keys) for c in r) for r in rows[:30]]
        if not score or max(score) < 2:
            continue
        hi = score.index(max(score))
        h = [c.lower() for c in rows[hi]]
        c_room = find(h, "ห้อง", "กลุ่มเรียน", "ชั้น", "class")
        c_id = find(h, "รหัส", "เลขประจำตัว", "id")
        c_pre = find(h, "คำนำหน้า")
        c_full = find(h, "ชื่อ-สกุล", "ชื่อ - สกุล", "ชื่อ-นามสกุล", "ชื่อ สกุล")
        c_first = c_full if c_full is not None else find(h, "ชื่อ")
        c_last = None if c_full is not None else find(h, "นามสกุล", "สกุล")
        default_room = norm_room(ws.title) or next(
            (norm_room(c) for r in rows[:hi] for c in r if norm_room(c)), None)
        for r in rows[hi + 1:]:
            get = lambda i: r[i] if i is not None and i < len(r) else ""
            name = " ".join(x for x in (get(c_pre) + get(c_first), get(c_last)) if x).strip()
            if not name or name.isdigit():
                continue
            room = norm_room(get(c_room)) or default_room
            if not room:
                continue
            out.setdefault(room, []).append([get(c_id), name])
    body = ",\n".join(f"  {json.dumps(k)}: {json.dumps(v, ensure_ascii=False)}" for k, v in sorted(out.items()))
    OUT.write_text(
        "// สร้างอัตโนมัติจาก tools/xlsx_to_students.py\n"
        "// รูปแบบ: \"ห้อง\": [[\"รหัสนักศึกษา\", \"ชื่อ-สกุล\"], ...]\n"
        f"window.STUDENTS = {{\n{body}\n}};\n", encoding="utf-8")
    for k, v in sorted(out.items()):
        print(f"{k:10} {len(v):4} คน")
    print(f"รวม {sum(map(len, out.values()))} คน -> {OUT}")


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    main(sys.argv[1])
