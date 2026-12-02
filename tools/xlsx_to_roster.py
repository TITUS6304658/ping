"""แปลงไฟล์ Excel แบ่งทีม CSR -> roster.js (ข้อมูลที่หน้าเว็บใช้)

วิธีใช้:  pip install openpyxl
          python tools/xlsx_to_roster.py ไฟล์.xlsx

รองรับชีต 2 แบบ (ดูจากหัวตารางแถวที่ 5):
  1) แบบทีม   : ทีม | ภารกิจ / พื้นที่ | คนในทีม | ชื่อ–สกุล | ห้อง | รหัสนักศึกษา | บทบาท | พี่รหัสที่เลือก | หมายเหตุ | ...
  2) แบบคู่ปลูก: กลุ่ม | ครอบครัว | คู่ที่ | สมาชิกคนที่ 1 | ห้อง | สมาชิกคนที่ 2 | ห้อง | ประเภท | หน้าที่ | รหัสน้อง 1 | รหัสน้อง 2 | พี่ตามฐานข้อมูล 1 | พี่ตามฐานข้อมูล 2
ไฟล์ต้องไม่ถูกเข้ารหัส/ล็อก
"""
import json
import re
import sys
from pathlib import Path

import openpyxl

OUT = Path(__file__).resolve().parent.parent / "roster.js"


def s(v):
    return "" if v is None else str(v).strip()


def tag_of(role):
    if "หัวหน้าทีม" in role and "ผู้ช่วย" not in role:
        return "L"
    if "ผู้ช่วย" in role:
        return "A"
    if "เพิ่ม" in role:
        return "X"
    return ""


def team_sheet(rows, groups):
    hdr = rows[4]
    col = {s(h): i for i, h in enumerate(hdr)}
    gnum = int(re.search(r"กลุ่ม\s*(\d+)", s(rows[0][0])).group(1))
    g = groups.setdefault(gnum, {"note": [s(rows[1][0]), s(rows[2][0])], "kind": "team", "units": []})
    by = {}
    for r in rows[5:]:
        if not s(r[0]):
            continue
        tid = s(r[col["ทีม"]])
        u = by.get(tid)
        if not u:
            u = by[tid] = {"id": tid.split("-")[-1], "task": s(r[col["ภารกิจ / พื้นที่"]]), "m": []}
            g["units"].append(u)
        name = s(r[col["ชื่อ–สกุล"]])
        role = s(r[col["บทบาท"]])
        mentor = s(r[col["พี่รหัสที่เลือก"]])
        u["m"].append({
            "n": name, "r": s(r[col["ห้อง"]]), "id": s(r[col["รหัสนักศึกษา"]]),
            "role": role, "t": tag_of(role),
            "mentor": "" if mentor == name else mentor,
            "note": s(r[col["หมายเหตุ"]]),
        })


def pair_sheet(rows, groups):
    notes = [s(rows[1][0]), s(rows[2][0])]
    fam = {}
    for r in rows[5:]:
        if r[0] is None or not s(r[1]):
            continue
        gnum = int(r[0])
        g = groups.setdefault(gnum, {"note": notes, "kind": "pair", "units": []})
        fid = s(r[1])
        u = fam.get(fid)
        if not u:
            u = fam[fid] = {"id": fid.split("-")[-1], "task": "ปลูกป่าชายเลน", "m": []}
            g["units"].append(u)
        pair, kind, job = int(r[2]), s(r[7]), s(r[8])
        for name, room, sid, mentor in ((r[3], r[4], r[9], r[11]), (r[5], r[6], r[10], r[12])):
            if not s(name):
                continue
            u["m"].append({
                "n": s(name), "r": s(room), "id": s(sid), "p": pair,
                "role": kind if "หมุนเวียน" in kind else f"คู่ที่ {pair} · {kind}",
                "job": job, "t": "P" if ".2/" in s(room) else "",
                "mentor": s(mentor), "note": "",
            })


def main(path):
    wb = openpyxl.load_workbook(path, data_only=True)
    groups = {}
    for ws in wb.worksheets:
        rows = [list(r) for r in ws.iter_rows(values_only=True)]
        if len(rows) < 6:
            continue
        hdr = [s(h) for h in rows[4]]
        if "ทีม" in hdr and "ชื่อ–สกุล" in hdr:
            team_sheet(rows, groups)
        elif "ครอบครัว" in hdr:
            pair_sheet(rows, groups)
        else:
            print("ข้ามชีต", ws.title)
    lines = [f"  {json.dumps(str(k))}: {json.dumps(v, ensure_ascii=False, separators=(',', ':'))}"
             for k, v in sorted(groups.items())]
    OUT.write_text("// สร้างอัตโนมัติจาก tools/xlsx_to_roster.py — อย่าแก้ด้วยมือ\n"
                   "window.ROSTER = {\n" + ",\n".join(lines) + "\n};\n", encoding="utf-8")
    for k, v in sorted(groups.items()):
        print(f"กลุ่ม {k}: {len(v['units'])} {'ทีม' if v['kind'] == 'team' else 'ครอบครัว'}, "
              f"{sum(len(u['m']) for u in v['units'])} คน")
    print("->", OUT)


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    main(sys.argv[1])
