"""Build the reviewed Botswana locality JSON from the Statistics Botswana 2022 PDF.

One-off source preparation utility. Requires pypdf and the downloaded official PDF.
The generated JSON is the deployable seed input; this utility is not required at runtime.
"""
from __future__ import annotations

import json
import re
import sys
from pathlib import Path

from pypdf import PdfReader

SOURCE_URL = "https://www.statsbots.org.bw/population-housing-census-2022-population-cities-towns-villages-associated-localities"
VERSION = "Statistics Botswana PHC 2022 locality tables (released 2022-12-22)"
PDF = Path(sys.argv[1])
OUT = Path(sys.argv[2])
reader = PdfReader(str(PDF))
pages = [(page.extract_text() or "").replace("\u2019", "'").replace("\u2013", "-") for page in reader.pages]

# The first tables list the eight statutory cities/towns and their official
# enumerated areas. Village and associated-locality tables then list the 28
# census districts and village groups. Each final locality code is scoped by
# its official district/group code so repeated names are not collapsed.
entries: list[dict[str, str | None]] = []
refs: set[str] = set()
country_ref = "BW"
entries.append({"ref": country_ref, "level": "country", "code": "BW", "display_name": "Botswana", "location_type": "country", "source_version": VERSION, "source_url": SOURCE_URL})

district_ref: str | None = None
group_ref: str | None = None
group_code_current: str | None = None
in_urban = False
urban_code: str | None = None

def add(ref: str, parent: str, level: str, code: str, name: str, typ: str, parent_code: str | None = None) -> None:
    if ref in refs:
        return
    refs.add(ref)
    entries.append({"ref": ref, "parent_ref": parent, "level": level, "code": code, "display_name": name.strip(), "location_type": typ, "source_parent_code": parent_code, "source_version": VERSION, "source_url": SOURCE_URL})

district_line = re.compile(r"^\s*(\d{1,2})\s+(.+?)\s+([\d,]+)\s+([\d,]+)\s+([\d,]+)\s*$")
urban_district_line = re.compile(r"^\s*(\d{1,2})\s*:?\s+(.+?)\s+([\d,]+)\s+([\d,]+)\s+([\d,]+)\s*$")
group_line = re.compile(r"^\s*(\d{1,2})-(\d{2})\s+(.+?)\s+Total\s+[\d,]+\s+[\d,]+\s+[\d,]+\s*$")
place_line = re.compile(r"^\s*(\d{3}):\s*(.*?)\s+(?:[\d,]+|-)(?:\s+(?:[\d,]+|-)){0,2}\s*$")

# Official urban listings occupy pages 1-15; rural tables start at printed page 11.
# Parse the urban table blocks by their parent headings, retaining listed
# extensions as associated localities under a stable city/town node.
for page_index, text in enumerate(pages):
    lines = text.splitlines()
    if page_index < 15:
        for line in lines:
            match = urban_district_line.match(line)
            if match:
                code, name = match.group(1), match.group(2).strip()
                # The rows at this indentation are the actual city/town totals.
                if code.zfill(2) in {"01", "02", "03", "04", "05", "06", "07"}:
                    normalized = re.sub(r"[^A-Z0-9]+", "-", name.upper()).strip("-")
                    urban_code = f"URBAN-{code.zfill(2)}"
                    district_ref = f"urban-{normalized.lower()}"
                    add(district_ref, country_ref, "district", urban_code, name, "city" if "city" in name.lower() else "town")
                    group_ref = None
                    group_code_current = None
                    in_urban = True
                    continue
            place = place_line.match(line)
            if in_urban and urban_code and place:
                local_code, name = place.group(1), place.group(2).strip()
                ref = f"{urban_code}-{local_code}"
                add(ref, district_ref or country_ref, "city", f"{urban_code}-{local_code}", name, "urban_locality")
        # Continue only through city/town listings. Rural part begins at page index 18.
        if page_index < 18:
            continue

    for line in lines:
        if "POPULATION OF VILLAGES" in line.upper():
            in_urban = False
        dm = district_line.match(line)
        if dm and not re.search(r"\d{1,2}-\d{2}", line):
            code, name = dm.group(1), dm.group(2).strip()
            # Avoid total rows and city headings already parsed above.
            if name and not name.lower().startswith("village "):
                district_ref = f"census-district-{code.zfill(2)}"
                add(district_ref, country_ref, "district", f"CENSUS-{code.zfill(2)}", name, "census_district")
                group_ref = None
                group_code_current = None
            continue
        gm = group_line.match(line)
        if gm and district_ref:
            parent_code = gm.group(1)
            if district_ref.endswith(parent_code.zfill(2)):
                group_code = f"{parent_code.zfill(2)}-{gm.group(2)}"
                # Keep the official group code on locality metadata while using
                # the normalized country -> census district -> locality path.
                group_ref = district_ref
                group_code_current = group_code
                continue
        pm = place_line.match(line)
        if pm and district_ref:
            code, name = pm.group(1), pm.group(2).strip()
            parent = group_ref or district_ref
            parent_code = parent.removeprefix("census-district-")
            ref = f"place-{parent_code}-{code}-{len(refs)}"
            low = name.lower()
            if low.startswith("village "): typ = "village"
            elif "cattle post" in low: typ = "cattle_post"
            elif "farm" in low or "ranch" in low: typ = "farm_or_ranch"
            elif "lands" in low: typ = "lands_area"
            elif "camp" in low: typ = "camp"
            else: typ = "associated_locality"
            add(ref, parent, "city", f"{parent_code}-{code}-{len(refs)}", name, typ, group_code_current)

OUT.parent.mkdir(parents=True, exist_ok=True)
OUT.write_text(json.dumps({"source": SOURCE_URL, "version": VERSION, "country_codes": {"alpha2": "BW", "alpha3": "BWA"}, "classification_note": "Botswana has no state/province tier in these tables. Census districts are modeled directly beneath country. The source village-group code is retained as source_parent_code metadata; it is not presented as an administrative district. Cities, towns, villages, and associated/non-affiliated settlements remain final locality entries with source codes and locality_type metadata.", "locations": entries}, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
print(json.dumps({"entries": len(entries), "districts": sum(e["level"] == "district" for e in entries), "localities": sum(e["level"] == "city" for e in entries), "output": str(OUT)}))
