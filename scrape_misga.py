#!/usr/bin/env python3
"""
Scrape MISGA club pages (static HTML) into a MySQL-importable .sql file.

Usage:
    pip install beautifulsoup4
    python scrape_misga.py ./club_pages -o misga_import.sql
    mysql -u USER -p DBNAME < misga_import.sql

Tables created:
    contacts            one row per person (name, phones, email); a person who
                        appears on several pages, or in several roles on one
                        page, is stored once
    clubs               one row per page; foreign keys misga_rep_id,
                        assistant_rep_id and general_manager_id -> contacts.id
    club_other_contacts any additional role (Head Pro, Director of Golf, ...):
                        club_id, contact_id, role
    club_directions     "From Baltimore...", "From the Eastern Shore..."

The parser is label-driven ("Payment:", "Tee Time:", "MISGA Rep:", headings that
start with "From ...") rather than tied to exact tag nesting, so small layout
differences between pages don't break it. Anything it doesn't recognise but that
looks like "Label: value" lands in the clubs.extras JSON column, and the script
prints warnings for pages missing key fields so you can spot outliers.
"""
import argparse
import json
import re
import sys
from pathlib import Path
from urllib.parse import urljoin

from bs4 import BeautifulSoup, Comment, NavigableString, Tag

HEADINGS = {"h1", "h2", "h3", "h4", "h5", "h6"}
BLOCKS = {"p", "div", "li", "td", "th", "tr", "table", "tbody", "ul", "ol",
          "section", "center", "blockquote", "body", "dl", "dt", "dd", "pre"}
SKIP = {"script", "style", "iframe", "img", "noscript", "head"}

PHONE_RE = re.compile(
    r"\(?\d{3}\)?[-.\s]\d{3}[-.]\d{4}(?:\s*(?:ext\.?|x)\s*\d+)?(?:\s*\([A-Za-z]+\))?", re.I)
EMAIL_RE = re.compile(r"[\w.+-]+@[\w-]+(?:\.[\w-]+)+")
# "Label: value" or "Label:" (value on the following lines). Labels have no digits,
# so times like "Apr - May 9:00 AM" are not mistaken for labels.
FIELD_RE = re.compile(r"^([A-Za-z][A-Za-z &/'\-]{0,60}?):\s*(.*)$")
ROLE_RE = re.compile(
    r"\b(rep|representative|manager|pro|professional|director|superintendent|"
    r"contact|secretary|president|owner|chairman|coordinator)\b", re.I)


STATES = {
    "alabama": "AL", "alaska": "AK", "arizona": "AZ", "arkansas": "AR", "california": "CA",
    "colorado": "CO", "connecticut": "CT", "delaware": "DE", "district of columbia": "DC",
    "florida": "FL", "georgia": "GA", "hawaii": "HI", "idaho": "ID", "illinois": "IL",
    "indiana": "IN", "iowa": "IA", "kansas": "KS", "kentucky": "KY", "louisiana": "LA",
    "maine": "ME", "maryland": "MD", "massachusetts": "MA", "michigan": "MI", "minnesota": "MN",
    "mississippi": "MS", "missouri": "MO", "montana": "MT", "nebraska": "NE", "nevada": "NV",
    "new hampshire": "NH", "new jersey": "NJ", "new mexico": "NM", "new york": "NY",
    "north carolina": "NC", "north dakota": "ND", "ohio": "OH", "oklahoma": "OK", "oregon": "OR",
    "pennsylvania": "PA", "rhode island": "RI", "south carolina": "SC", "south dakota": "SD",
    "tennessee": "TN", "texas": "TX", "utah": "UT", "vermont": "VT", "virginia": "VA",
    "washington": "WA", "west virginia": "WV", "wisconsin": "WI", "wyoming": "WY",
}
_STATE_ORDER = sorted(STATES.items(), key=lambda kv: -len(kv[0]))


# --------------------------------------------------------------------------
# HTML -> list of blocks
# --------------------------------------------------------------------------
def linearize(root):
    """Flatten the page into blocks: headings, hr dividers, paragraphs, list items.
    <br> becomes a line break inside a block."""
    blocks, buf = [], []

    def flush(kind="p"):
        text = "".join(buf)
        buf.clear()
        lines = [" ".join(l.split()) for l in text.split("\n")]
        lines = [l for l in lines if l]
        if lines:
            blocks.append({"kind": kind, "lines": lines})

    def walk(node, kind="p"):
        for ch in node.children:
            if isinstance(ch, Comment):
                continue
            if isinstance(ch, NavigableString):
                buf.append(str(ch))
                continue
            if not isinstance(ch, Tag):
                continue
            n = ch.name
            if n in SKIP:
                continue
            if n == "br":
                buf.append("\n")
            elif n == "hr":
                flush(kind)
                blocks.append({"kind": "hr", "lines": []})
            elif n in HEADINGS:
                flush(kind)
                text = " ".join(ch.get_text(" ", strip=True).split())
                if text:
                    blocks.append({"kind": "h", "level": int(n[1]), "lines": [text]})
            elif n in BLOCKS:
                flush(kind)
                walk(ch, "li" if n == "li" else kind)
                flush("li" if n == "li" else kind)
            elif n == "a" and (ch.get("href") or "").lower().startswith("mailto:"):
                addr = ch["href"][7:].split("?")[0].strip()
                text = ch.get_text(" ", strip=True)
                buf.append(" " + (text if "@" in text else f"{text} {addr}") + " ")
            else:  # inline: a, b, i, font, span, ...
                walk(ch, kind)

    walk(root)
    flush()
    return blocks


# --------------------------------------------------------------------------
# Page parsing
# --------------------------------------------------------------------------
def parse_address(line):
    """'Myersville, Maryland 21773' or 'Easton, MD 21601' -> (text before state, 'MD', zip)."""
    m = re.search(r"\b(\d{5})(?:-\d{4})?$", line)
    if not m:
        return None
    rest = line[:m.start()].rstrip(" ,.")
    low = rest.lower()
    for name, abbr in _STATE_ORDER:
        for cand in (name, abbr.lower()):
            if low.endswith(cand) and (len(low) == len(cand) or not low[-len(cand) - 1].isalpha()):
                pre = rest[:len(rest) - len(cand)].rstrip(" ,.")
                return (pre, abbr, m.group(1)) if pre else None
    return None


def split_fields(lines):
    """Group a block's lines into 'Label: value' fields. Lines that follow a label
    (e.g. a phone number under 'Pro Shop:') belong to that field. A line ending in
    '/' is joined to the next ('Scheduling/' + 'Assistant Rep:')."""
    merged = []
    for ln in lines:
        if merged and merged[-1].endswith("/"):
            merged[-1] += ln
        else:
            merged.append(ln)
    fields, free = [], []
    for ln in merged:
        m = FIELD_RE.match(ln)
        if m and not m.group(2).startswith("//"):  # "//" -> it was a URL like https://...
            fields.append({"label": m.group(1).strip(), "value": m.group(2).strip(), "more": []})
        elif fields:
            fields[-1]["more"].append(ln)
        else:
            free.append(ln)
    return fields, free


def parse_contact(role, body):
    text = "\n".join(body)
    phones = [re.sub(r"\s+", " ", m.group()).strip() for m in PHONE_RE.finditer(text)]
    emails = EMAIL_RE.findall(text)
    names = [l for l in body if not PHONE_RE.search(l) and not EMAIL_RE.search(l)]
    return {
        "role": role,
        "name": "; ".join(names) or None,
        "phones": "; ".join(phones) or None,
        "email": emails[0] if emails else None,
    }


def find_website(soup):
    """First external link that isn't a MISGA sign-up page, a scorecard or a map."""
    for a in soup.find_all("a", href=True):
        href = a["href"].strip()
        low = href.lower()
        if not low.startswith(("http://", "https://")):
            continue
        if any(x in low for x in ("scorecard", "signup", "sign-up", "misga.org", "google.", "maps.")):
            continue
        return href
    return None


def find_map(soup):
    """URL of the embedded Google map (or a link to one), if the page has it."""
    for tag in soup.find_all("iframe", src=True):
        if "maps" in tag["src"]:
            return tag["src"]
    for a in soup.find_all("a", href=True):
        if "google.com/maps" in a["href"] or "goo.gl/maps" in a["href"]:
            return a["href"]
    return None


def parse_page(path, base_url):
    raw = Path(path).read_bytes()  # bytes -> bs4 sniffs the encoding itself
    soup = BeautifulSoup(raw, "html.parser")
    blocks = linearize(soup.body or soup)

    club = {"slug": Path(path).stem.lower()}

    # name: first <h1>, falling back to <title>
    h1 = next((b["lines"][0] for b in blocks if b["kind"] == "h" and b["level"] == 1), None)
    if not h1 and soup.title:
        h1 = re.sub(r"^MISGA Member Club:\s*", "", soup.title.get_text(strip=True))
    club["name"] = h1

    img = soup.find("img", src=re.compile(r"club_pics", re.I))
    club["image_url"] = urljoin(base_url, img["src"]) if img else None
    club["website_url"] = find_website(soup)
    club["map_embed_url"] = find_map(soup)

    contacts, directions, notes, extras = [], [], [], {}
    dir_notes, cost_extra, free_by_section = [], [], {}
    section, in_dirs, cost_section, seen_h1 = 0, False, None, False

    i = 0
    while i < len(blocks):
        b = blocks[i]
        kind = b["kind"]

        if kind == "hr":
            section += 1
            in_dirs = False
            i += 1
            continue

        if kind == "h":
            if b["level"] == 1:
                seen_h1 = True
            text = b["lines"][0].rstrip(":")
            if re.match(r"from\b", text, re.I) and i + 1 < len(blocks) \
                    and blocks[i + 1]["kind"] in ("p", "li"):
                # one step per source line, kept as separate lines
                directions.append((text, "\n".join(blocks[i + 1]["lines"])))
                in_dirs = True
                i += 2
                continue
            in_dirs = False
            i += 1
            continue

        if kind == "li":
            if seen_h1:  # ignore nav-bar list items before the club name
                notes.append(" ".join(b["lines"]))
            i += 1
            continue

        lines = b["lines"]

        # plain text right after the directions, e.g. "Yardage Devices Allowed..."
        if in_dirs and not any(FIELD_RE.match(l) for l in lines):
            dir_notes.append(" ".join(lines))
            i += 1
            continue
        in_dirs = False

        # address: "<street>" then "<City>, <State name or code> <zip>"
        if "city" not in club:
            for k, line in enumerate(lines):
                a = parse_address(line)
                if a:
                    pre, state, zipc = a
                    if "," in pre:
                        street, city = pre.rsplit(",", 1)
                    else:
                        city, street = pre, (lines[k - 1] if k > 0 else None)
                    club.update(street=street.strip() if street else None,
                                city=city.strip(), state=state, zip=zipc)
                    break

        fields, free = split_fields(lines)
        # label on its own, value in the next paragraph:  "MISGA Rep:" <p>Name...</p>
        if fields and not fields[-1]["value"] and not fields[-1]["more"] \
                and i + 1 < len(blocks) and blocks[i + 1]["kind"] == "p":
            i += 1
            fields[-1]["more"] = blocks[i]["lines"]

        for f in fields:
            label = f["label"]
            lk = label.lower()
            vals = [v for v in [f["value"]] + f["more"] if v]

            if "website" in lk or "scorecard" in lk:
                continue  # taken from the page's links instead
            if re.search(r"mixer|cost|fee|price", lk) and "cost_label" not in club:
                club["cost_label"] = label
                am = re.search(r"\$\s*(\d+(?:\.\d{2})?)", vals[0] if vals else "")
                club["cost_amount"] = am.group(1) if am else None
                cost_section = section
                for extra in vals[1:]:  # e.g. "Payment is by Cash or Credit Card"
                    pm = re.match(r"payment\s*(?:is\s*)?(?:by\s*)?:?\s*(.+)", extra, re.I)
                    if pm:
                        club["payment"] = pm.group(1)
                    else:
                        cost_extra.append(extra)
            elif lk.startswith("payment"):
                club["payment"] = "; ".join(vals) or None
            elif re.match(r"tee\s*times?", lk):
                pass  # tee times are intentionally not stored
            elif lk.startswith("pro shop"):
                club["pro_shop_phone"] = "; ".join(vals) or None
            elif ROLE_RE.search(lk) and vals:
                contacts.append(parse_contact(label, vals))
            elif vals:
                extras[label] = "; ".join(vals)

        if free:
            free_by_section.setdefault(section, []).extend(free)
        i += 1

    notes_cost = cost_extra + (free_by_section.get(cost_section, []) if cost_section is not None else [])
    club["cost_notes"] = " ".join(notes_cost) or None
    club["directions_notes"] = " ".join(dir_notes) or None
    club["notes"] = "\n".join(notes) or None
    club["extras"] = json.dumps(extras, ensure_ascii=False) if extras else None
    return club, contacts, directions


# --------------------------------------------------------------------------
# Contacts: de-duplicated people, linked to clubs by role
# --------------------------------------------------------------------------
def role_slot(role):
    """Map a role label to a foreign-key column in clubs (or None)."""
    r = role.lower()
    if "assistant" in r and "rep" in r:
        return "assistant_rep_id"
    if "general manager" in r:
        return "general_manager_id"
    if re.search(r"\brep", r):
        return "misga_rep_id"
    return None


class ContactBook:
    """Stores each person once. The same person in two roles at one club is
    matched by name; across clubs, by name + email (or name + phones)."""

    def __init__(self):
        self.rows, self.by_key = [], {}

    def get_id(self, c, club_id, club_names):
        name = c["name"] or c["email"] or c["phones"] or "Unknown"
        nl = name.lower()
        if nl in club_names:
            row = club_names[nl]
        else:
            if c["email"]:
                key = ("e", nl, c["email"].lower())
            elif c["phones"]:
                key = ("p", nl, c["phones"])
            else:
                key = ("c", club_id, nl)
            row = self.by_key.get(key)
            if row is None:
                row = {"id": len(self.rows) + 1, "name": name, "phones": None, "email": None}
                self.rows.append(row)
                self.by_key[key] = row
            club_names[nl] = row
        row["phones"] = row["phones"] or c["phones"]
        row["email"] = row["email"] or c["email"]
        return row["id"]


# --------------------------------------------------------------------------
# SQL output
# --------------------------------------------------------------------------
SCHEMA = """
CREATE TABLE IF NOT EXISTS contacts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  phones VARCHAR(255),
  email VARCHAR(255),
  ghin VARCHAR(20) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clubs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(100) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  street VARCHAR(200), city VARCHAR(100), state CHAR(2), zip VARCHAR(10),
  misga_rep_id INT UNSIGNED NULL,
  assistant_rep_id INT UNSIGNED NULL,
  general_manager_id INT UNSIGNED NULL,
  website_url VARCHAR(500), image_url VARCHAR(500), map_embed_url TEXT,
  pro_shop_phone VARCHAR(100),
  cost_label VARCHAR(100), cost_amount DECIMAL(8,2),
  payment VARCHAR(255), cost_notes TEXT,
  directions_notes TEXT, notes TEXT, extras JSON,
  FOREIGN KEY (misga_rep_id) REFERENCES contacts(id) ON DELETE SET NULL,
  FOREIGN KEY (assistant_rep_id) REFERENCES contacts(id) ON DELETE SET NULL,
  FOREIGN KEY (general_manager_id) REFERENCES contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS club_other_contacts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  club_id INT UNSIGNED NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  role VARCHAR(100) NOT NULL,
  FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
  FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS club_directions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  club_id INT UNSIGNED NOT NULL,
  sort_order TINYINT UNSIGNED NOT NULL,
  route_from VARCHAR(200), directions TEXT,
  FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
"""

CLUB_COLS = ["id", "slug", "name", "street", "city", "state", "zip",
             "misga_rep_id", "assistant_rep_id", "general_manager_id",
             "website_url", "image_url", "map_embed_url", "pro_shop_phone",
             "cost_label", "cost_amount", "payment", "cost_notes",
             "directions_notes", "notes", "extras"]

_ESC = {"\\": "\\\\", "'": "\\'", "\n": "\\n", "\r": "\\r", "\0": "\\0", "\x1a": "\\Z"}


def q(v):
    if v is None:
        return "NULL"
    if isinstance(v, (int, float)):
        return str(v)
    return "'" + "".join(_ESC.get(c, c) for c in str(v)) + "'"


def insert(table, cols, row):
    return f"INSERT INTO {table} ({', '.join(cols)}) VALUES ({', '.join(q(row.get(c)) for c in cols)});"


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("input_dir", help="folder containing the club .htm/.html files")
    ap.add_argument("-o", "--output", default="misga_import.sql")
    ap.add_argument("--glob", default="*.htm*", help="file pattern (default: *.htm*)")
    ap.add_argument("--base-url", default="https://www.misga.org/club_pages/",
                    help="used to turn relative image paths into absolute URLs")
    ap.add_argument("--drop", action="store_true",
                    help="DROP all tables first (re-runnable import; deletes existing data in them)")
    args = ap.parse_args()

    files = sorted(Path(args.input_dir).glob(args.glob))
    if not files:
        sys.exit(f"No files matching {args.glob} in {args.input_dir}")

    book = ContactBook()
    clubs_rows, others_rows, dir_rows, warnings = [], [], [], []
    club_id = 0

    for f in files:
        try:
            club, contacts, directions = parse_page(f, args.base_url)
        except Exception as e:  # keep going; report at the end
            warnings.append(f"{f.name}: FAILED to parse ({e})")
            continue
        if not club.get("name") or "city" not in club:
            warnings.append(f"{f.name}: skipped (no club name/address found - not a club page?)")
            continue
        club_id += 1
        club["id"] = club_id

        club_names = {}
        for c in contacts:
            cid = book.get_id(c, club_id, club_names)
            slot = role_slot(c["role"])
            if slot and club.get(slot) is None:
                club[slot] = cid
            else:
                others_rows.append({"club_id": club_id, "contact_id": cid, "role": c["role"]})

        for n, (frm, text) in enumerate(directions, 1):
            dir_rows.append({"club_id": club_id, "sort_order": n, "route_from": frm, "directions": text})
        clubs_rows.append(club)

        missing = [k for k in ("website_url", "pro_shop_phone", "cost_amount")
                   if not club.get(k)]
        if not contacts:
            missing.append("contacts")
        if not directions:
            missing.append("directions")
        if missing:
            warnings.append(f"{f.name}: missing {', '.join(missing)}")

    out = ["SET NAMES utf8mb4;", "START TRANSACTION;"]
    if args.drop:
        out += [f"DROP TABLE IF EXISTS {t};" for t in
                ("club_directions", "club_other_contacts", "clubs", "contacts")]
    out.append(SCHEMA)
    out += [insert("contacts", ["id", "name", "phones", "email"], r) for r in book.rows]
    out += [insert("clubs", CLUB_COLS, r) for r in clubs_rows]
    out += [insert("club_other_contacts", ["club_id", "contact_id", "role"], r) for r in others_rows]
    out += [insert("club_directions", ["club_id", "sort_order", "route_from", "directions"], r) for r in dir_rows]
    out.append("COMMIT;")
    Path(args.output).write_text("\n".join(out) + "\n", encoding="utf-8")

    print(f"Wrote {len(clubs_rows)} clubs, {len(book.rows)} unique contacts, "
          f"{len(others_rows)} extra-role links, {len(dir_rows)} direction blocks -> {args.output}")
    if warnings:
        print("\nCheck these pages:")
        for w in warnings:
            print("  -", w)


if __name__ == "__main__":
    main()
