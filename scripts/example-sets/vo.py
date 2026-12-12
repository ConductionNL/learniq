#!/usr/bin/env python3
# SPDX-License-Identifier: EUPL-1.2
# Copyright (C) 2026 Conduction B.V.
"""Build lib/Settings/profiles/vo.json, the secondary school example set.

One fictional havo/vwo school, Zuiddrecht College in the fictional town of
Zuiddrecht, through one complete school year (2025-2026): an
onderbouw building for years 1 and 2 and a main building for years 3 to 6,
eleven classes from the havo/vwo brugklas to havo 5 and vwo 6, about 300
pupils with their guardians, a mentor and subject teachers per class, a school
day per class per day with the absences, late arrivals and early departures a
secondary school records, three verzuim flags, three report periods ending in
three toetsweken, the leerjaar 3 profielkeuze, the exam classes' schoolexamen
(SE) grades on a PTA with their SE final grades, one schooladvies received at
intake, and the decaan, zorgcoordinator and attendance desk at work.

THE STORY LAYER. On top of that year sits one pupil's autumn of 2026-2027,
pinned to Monday 5 October 2026 (week 41): Fenna de Jong of class 3HV-B
(havo/vwo leerjaar 3), with the names the learniq boards on
identity.conduction.nl/screens draw. Her mentor Pieter Jansen, her Monday
lessons with a room change and a cancelled lesson, the grades behind her
averages, this week's homework and tests, her absence, the 3HV-B
mentor-talk round and the school calendar are added by add_story()
after every other object, with no draw from the main random stream, so no
earlier uuid or value moves. See openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md.

WHY A SCRIPT. The set is several thousand objects that must agree with each
other: an absence falls on a school day of the pupil's own class, a late
arrival is marked by a teacher of that class who works that weekday, a grade
is never given on a day the pupil was absent, an SE final grade is the
weighted average of its SE grades, and a report card counts that pupil's marks
and shows that pupil's grades. Hand-editing that is how sets drift. The script
is deterministic (fixed seed), so running it again produces the same file byte
for byte, and a reviewer reads the rules here rather than megabytes of JSON.

THE CONTRACT. openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md. Every rule is
checked by tests/Unit/Settings/ExampleSetDescriptorContractTest.php, and the
story by tests/Unit/Settings/SecondarySchoolExampleSetTest.php; run both after
regenerating.

Usage:
    python3 scripts/example-sets/vo.py            write the file
    python3 scripts/example-sets/vo.py --check    exit 1 when the file on disk differs

Nothing here is real: no real school, BRIN, person, address or phone number.
Postcodes start with 0 and phone numbers with 06-0, which the Netherlands never
issues; the BRIN 00X2 ends in a digit, which DUO never assigns.
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import math
import os
import random
from decimal import ROUND_HALF_UP, Decimal
import sys
from zoneinfo import ZoneInfo
from example_set import file_of, report_card_file

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
OUT = os.path.join(ROOT, "lib", "Settings", "profiles", "vo.json")
AMS = ZoneInfo("Europe/Amsterdam")
TENANT = "00000000-0000-4000-8000-000000000000"
SET = "vo"
SET_NUMBER = "02"
YEAR = "2025-2026"
NEXT_YEAR = "2026-2027"
FIRST_DAY = dt.date(2025, 8, 18)
LAST_DAY = dt.date(2026, 7, 10)
# The exam classes stop before the central exam (CE) starts in May.
EXAM_LAST_DAY = dt.date(2026, 4, 17)

# Schema number (the TTTT group of the uuid) per bucket, in load order.
# Parents come before children; removal runs in reverse.
SCHEMAS = [
    "school",
    "vestiging",
    "room",
    "grade-scale",
    "course",
    "curriculum-plan",
    "programme",
    "cohort",
    "staff",
    "learner-profile",
    "enrolment",
    "subjectteacherassignment",
    "report-period",
    "admissions-round",
    "admission",
    "school-advies",
    "subject-choice",
    "session",
    "excuse-request",
    "attendance-record",
    "attendance-threshold",
    "attendance-flag",
    "exam",
    "exam-accommodation",
    "grade-entry",
    "final-grade",
    "report-card",
    "support-request",
    "dossier-note",
    "standby-slot",
    "lesson-note",
    "timetable-visibility-policy",
    # Appended, not inserted, so every earlier bucket keeps its uuid group.
    "session-change-batch",
    "display-screen",
    "elective-offer",
    "elective-sign-up",
    "enrolment-forecast",
    # The story layer (example-sets-are-the-four-schools): appended for the same reason.
    "attendance-summary",
    "conference-round",
    "teacher-availability",
    "conference-slot",
    "school-event",
    "assignment",
    # The board layer (add_boards): appended for the same reason.
    "exam-period",
    "fraud-case",
    "fee-item",
    "confidential-note",
    # The pupil boards (add_board_pupils): appended for the same reason.
    "submission",
    "submission-mark",
    "regulation",
    # The lesson and store boards (add_lesson_and_store_boards): appended for the same reason.
    "lesson",
    "material",
    "shared-course-package",
    # The guardian, certificate, peer review and item bank boards (add_guardian_and_item_bank_boards): appended for the
    # same reason.
    "credential",
    "peer-review",
    "item-bank",
    "item",
    # Appended last (leave-requests-decided-by-the-school): every earlier schema keeps its uuid namespace.
    "leave-request",
    # The public test week (portal-public-index): appended for the same reason.
    "exam-sitting",
]

# The same fictional region as the primary school set, so both sets agree.
HOLIDAYS = [
    ("Herfstvakantie", dt.date(2025, 10, 20), dt.date(2025, 10, 24)),
    ("Kerstvakantie", dt.date(2025, 12, 22), dt.date(2026, 1, 2)),
    ("Voorjaarsvakantie", dt.date(2026, 2, 16), dt.date(2026, 2, 20)),
    ("Goede Vrijdag en Tweede Paasdag", dt.date(2026, 4, 3), dt.date(2026, 4, 6)),
    ("Meivakantie", dt.date(2026, 4, 27), dt.date(2026, 5, 8)),
    ("Hemelvaart", dt.date(2026, 5, 14), dt.date(2026, 5, 15)),
    ("Tweede Pinksterdag", dt.date(2026, 5, 25), dt.date(2026, 5, 25)),
]
STUDY_DAYS = [
    (dt.date(2025, 10, 1), "Studiedag team"),
    (dt.date(2025, 11, 26), "Rapportvergaderingen periode 1"),
    (dt.date(2026, 3, 11), "Rapportvergaderingen periode 2"),
    (dt.date(2026, 6, 29), "Rapportvergaderingen overgang"),
]
PERIODS = [
    ("1", "Periode 1", FIRST_DAY, dt.date(2025, 11, 21)),
    ("2", "Periode 2", dt.date(2025, 11, 24), dt.date(2026, 3, 6)),
    ("3", "Periode 3", dt.date(2026, 3, 9), LAST_DAY),
]
# Toetsweek per period for the non-exam classes; the exam classes sit their
# SE1 and SE2 in the first two and SE3 in their own SE week before Easter.
TOETSWEKEN = {
    "1": (dt.date(2025, 11, 10), dt.date(2025, 11, 14)),
    "2": (dt.date(2026, 3, 2), dt.date(2026, 3, 6)),
    "3": (dt.date(2026, 6, 15), dt.date(2026, 6, 19)),
}
SE_WEKEN = {
    "1": TOETSWEKEN["1"],
    "2": TOETSWEKEN["2"],
    "3": (dt.date(2026, 3, 30), dt.date(2026, 4, 2)),
}
# Toets slots in a toetsweek: start, end.
SLOTS = [((8, 30), (10, 10)), ((10, 40), (12, 20)), ((13, 0), (14, 40))]
# The bell: lesson hour n runs from BELL[n-1][0] to BELL[n-1][1], 50 minutes.
BELL = [((8, 30), (9, 20)), ((9, 20), (10, 10)), ((10, 30), (11, 20)), ((11, 20), (12, 10)),
        ((12, 40), (13, 30)), ((13, 30), (14, 20)), ((14, 30), (15, 20)), ((15, 20), (16, 10))]
LESSON = 50
WEEKDAYS = ["monday", "tuesday", "wednesday", "thursday", "friday"]
DAG = ["maandag", "dinsdag", "woensdag", "donderdag", "vrijdag", "zaterdag", "zondag"]
MAAND = ["januari", "februari", "maart", "april", "mei", "juni", "juli", "augustus", "september", "oktober", "november", "december"]

BOYS = [
    "Daan", "Sem", "Luuk", "Bram", "Finn", "Milan", "Levi", "Noah", "Jesse", "Thijs", "Mees", "Siem", "Julian", "Ruben",
    "Jayden", "Lars", "Thomas", "Tim", "Stijn", "Gijs", "Adam", "Mohammed", "Yusuf", "Liam", "Olivier", "Hugo", "Otis",
    "Teun", "Boaz", "Jens", "Guus", "Hidde", "Floris", "Vince", "Ravi", "Koen", "Joep", "Sven", "Niek", "Mats", "Ayoub",
    "Rayan", "Dex", "Kaan", "Wessel", "Jurre", "Owen", "Stan",
]
GIRLS = [
    "Emma", "Julia", "Mila", "Tess", "Sophie", "Zoë", "Sara", "Nora", "Yara", "Eva", "Evi", "Liv", "Lotte", "Noor",
    "Saar", "Lieke", "Fleur", "Anna", "Nina", "Maud", "Isa", "Roos", "Fenna", "Lina", "Amira", "Hanna", "Jasmijn",
    "Floor", "Ilse", "Vera", "Femke", "Esmee", "Norah", "Elin", "Luna", "Fay", "Mirthe", "Sanne", "Iris", "Merel", "Ines",
    "Salma", "Demi", "Puck", "Romy", "Silke", "Hira", "Jade",
]
ADULT_M = ["Mark", "Peter", "Jeroen", "Bas", "Martijn", "Erik", "Rick", "Dennis", "Tarik", "Hasan", "Joost", "Wouter",
           "Sander", "Niels", "Arjen", "Pieter", "Ricardo", "Karim", "Vincent", "Maarten", "Yilmaz", "Edwin"]
ADULT_F = ["Linda", "Sanne", "Esther", "Marloes", "Anouk", "Kim", "Iris", "Fatima", "Laura", "Nicole", "Petra", "Judith",
           "Ingrid", "Samira", "Eline", "Mirjam", "Chantal", "Naima", "Monique", "Hatice", "Carolien", "Wendy"]
SURNAME_HEAD = ["Esdoorn", "Varen", "Brem", "Tijm", "Salie", "Lavendel", "Vlas", "Rogge", "Kamille", "Hop", "Mos",
                "Heuvel", "Kreek", "Schelp", "Duinriet", "Zegge", "Wederik", "Boekweit", "Munt", "Klaver"]
SURNAME_TAIL = ["hof", "kamp", "veld", "hout", "laan", "brink", "horst", "dal", "meer", "wijk", "berg", "rode", "stein", "gaard"]
STREETS = ["Esdoornlaan", "Varenstraat", "Bremweg", "Tijmhof", "Saliepad", "Lavendelhof", "Vlasakker", "Roggeveld",
           "Kamillestraat", "Hoppepad", "Mosveen", "Heuvelrug", "Kreekoever", "Schelpenpad"]
PRIOR_SCHOOLS = ["Voorbeeldschool De Wilgenboom", "Voorbeeldschool Het Kompas", "Voorbeeldschool De Vlinderhof",
                 "Voorbeeldschool De Regenboog", "Voorbeeldschool Het Mozaïek", "Voorbeeldschool De Esdoornhoeve"]

# Subject code: (course name, teaching language, grading offset).
SUBJECTS = {
    "NE": ("Nederlands", "nl", 0.0),
    "EN": ("Engels", "en", 0.2),
    "FA": ("Frans", "fr", -0.2),
    "DU": ("Duits", "de", -0.1),
    "WI": ("Wiskunde", "nl", -0.1),
    "WA": ("Wiskunde A", "nl", -0.1),
    "WB": ("Wiskunde B", "nl", -0.3),
    "GS": ("Geschiedenis", "nl", 0.1),
    "AK": ("Aardrijkskunde", "nl", 0.1),
    "EC": ("Economie", "nl", 0.0),
    "BE": ("Bedrijfseconomie", "nl", 0.0),
    "BI": ("Biologie", "nl", 0.1),
    "NASK": ("Natuur- en scheikunde", "nl", -0.1),
    "NA": ("Natuurkunde", "nl", -0.3),
    "SK": ("Scheikunde", "nl", -0.2),
    "MA": ("Maatschappijleer", "nl", 0.3),
    "CKV": ("Culturele en kunstzinnige vorming", "nl", 0.5),
    "LO": ("Lichamelijke opvoeding", "nl", 0.6),
    "BV": ("Beeldende vorming", "nl", 0.4),
    "MU": ("Muziek", "nl", 0.4),
}
ONDERBOUW_SUBJECTS = {
    1: ["NE", "EN", "FA", "WI", "GS", "AK", "BI", "LO", "BV", "MU"],
    2: ["NE", "EN", "FA", "DU", "WI", "GS", "AK", "BI", "NASK", "LO", "BV", "MU"],
    3: ["NE", "EN", "FA", "DU", "WI", "GS", "AK", "EC", "BI", "NA", "SK", "LO", "BV"],
}
# Gemeenschappelijk deel per stream and leerjaar (bovenbouw), before the package.
COMMON = {
    ("havo", 4): ["NE", "EN", "MA", "CKV", "LO"],
    ("havo", 5): ["NE", "EN", "LO"],
    ("vwo", 4): ["NE", "EN", "MA", "CKV", "LO"],
    ("vwo", 5): ["NE", "EN", "CKV", "LO"],
    ("vwo", 6): ["NE", "EN", "LO"],
}
KERNVAKKEN = ["NE", "EN", "WI"]
PROFILES = ["CM", "EM", "NG", "NT"]
PROFILE_WEIGHTS = [20, 35, 25, 20]
# Package electives per stream and profile; vwo adds a second foreign language.
PACKAGES = {
    "havo": {
        "CM": [["GS", "AK", "DU", "BV"], ["GS", "AK", "FA", "EC"]],
        "EM": [["EC", "WA", "GS", "BE"], ["EC", "WA", "AK", "BE"], ["EC", "WA", "GS", "DU"]],
        "NG": [["BI", "SK", "WA", "AK"], ["BI", "SK", "WB", "NA"]],
        "NT": [["NA", "SK", "WB", "BI"], ["NA", "SK", "WB", "EC"]],
    },
    "vwo": {
        "CM": [["GS", "WA", "AK", "BV"], ["GS", "WA", "AK", "EC"]],
        "EM": [["EC", "WA", "GS", "BE"], ["EC", "WB", "AK", "BE"]],
        "NG": [["BI", "SK", "WA", "NA"], ["BI", "SK", "WB", "AK"]],
        "NT": [["NA", "SK", "WB", "BI"], ["NA", "SK", "WB", "EC"]],
    },
}
ELECTIVES = ["FA", "DU", "WA", "WB", "GS", "AK", "EC", "BE", "BI", "NA", "SK", "BV"]
PACKAGE_RULES = {"havo": (4, 5), "vwo": (5, 6)}

# Class, leerjaar, stream (hv = havo/vwo brugklas), size, location key, room key,
# lesson hours per weekday (Monday to Friday).
CLASSES = [
    ("1HV1", 1, "hv", 28, "onderbouw", "O1.01", [7, 6, 5, 7, 6]),
    ("1HV2", 1, "hv", 28, "onderbouw", "O1.02", [6, 7, 5, 6, 7]),
    ("2H1", 2, "havo", 28, "onderbouw", "O1.03", [7, 7, 5, 6, 6]),
    ("2V1", 2, "vwo", 27, "onderbouw", "O1.04", [7, 6, 6, 7, 6]),
    ("3H1", 3, "havo", 27, "hoofd", "H1.01", [8, 7, 5, 7, 6]),
    ("3V1", 3, "vwo", 26, "hoofd", "H1.02", [7, 8, 6, 7, 6]),
    ("4H1", 4, "havo", 28, "hoofd", "H1.03", [8, 7, 6, 7, 6]),
    ("4V1", 4, "vwo", 26, "hoofd", "H1.04", [8, 8, 6, 7, 6]),
    ("5H1", 5, "havo", 26, "hoofd", "H1.05", [8, 7, 6, 8, 5]),
    ("5V1", 5, "vwo", 25, "hoofd", "H1.06", [8, 8, 6, 7, 6]),
    ("6V1", 6, "vwo", 25, "hoofd", "H1.07", [8, 7, 6, 8, 5]),
]
EXAM_CLASSES = {"5H1": "havo 5", "6V1": "vwo 6"}
# The class name people read, in the scheme the boards draw (LqCoTestWeek: 2A to 2D,
# 3HV-A, 3HV-B, 4H1, 4V1). Only a display string: the keys above stay the script's own.
# The story layer's class of 2026-2027 is 3HV-B.
CLASS_NAMES = {
    "1HV1": "1A", "1HV2": "1B", "2H1": "2A", "2V1": "2B", "3H1": "3HV-A", "3V1": "3V1",
    "4H1": "4H1", "4V1": "4V1", "5H1": "5H1", "5V1": "5V1", "6V1": "6V1",
}
MENTORS = {
    "1HV1": "vo-docent-02", "1HV2": "vo-docent-16", "2H1": "vo-docent-04", "2V1": "vo-docent-11",
    "3H1": "vo-docent-08", "3V1": "vo-docent-12", "4H1": "vo-docent-13", "4V1": "vo-docent-15",
    "5H1": "vo-docent-10", "5V1": "vo-docent-05", "6V1": "vo-docent-01",
}
# Teachers: user id, display name, subjects, degree (1 = eerstegraads), working days.
TEACHERS = [
    ("vo-docent-01", "Pieter Jansen", ["NE"], 1, WEEKDAYS),
    ("vo-docent-02", "Jeroen Bremhof", ["NE"], 2, ["monday", "tuesday", "wednesday", "thursday"]),
    ("vo-docent-03", "Fatma Yildiz", ["EN"], 1, WEEKDAYS),
    ("vo-docent-04", "Karim Saliedal", ["EN"], 2, ["monday", "tuesday", "thursday", "friday"]),
    ("vo-docent-05", "Esther Lavendelmeer", ["FA"], 1, ["monday", "tuesday", "wednesday", "thursday"]),
    ("vo-docent-06", "Pieter Vlasbrink", ["DU"], 1, ["tuesday", "wednesday", "thursday", "friday"]),
    ("vo-docent-07", "Sander Bos", ["WB", "WA"], 1, WEEKDAYS),
    ("vo-docent-08", "Bas Kamillehorst", ["WI"], 2, WEEKDAYS),
    ("vo-docent-09", "Laura Hopgaard", ["WA", "WI"], 1, ["monday", "wednesday", "thursday", "friday"]),
    ("vo-docent-10", "Joost Willems", ["GS"], 1, WEEKDAYS),
    ("vo-docent-11", "Naima Vos", ["GS", "MA"], 2, ["monday", "tuesday", "wednesday", "friday"]),
    ("vo-docent-12", "Wouter Mulder", ["AK"], 1, WEEKDAYS),
    ("vo-docent-13", "Thomas de Boer", ["EC"], 1, ["monday", "tuesday", "thursday", "friday"]),
    ("vo-docent-14", "Ellen Hendriks", ["BE", "EC"], 1, ["monday", "tuesday", "wednesday", "thursday"]),
    ("vo-docent-15", "Anouk Smit", ["BI"], 1, WEEKDAYS),
    ("vo-docent-16", "Niels Wederikdal", ["BI"], 2, ["tuesday", "wednesday", "thursday", "friday"]),
    ("vo-docent-17", "Mirjam Boekweitkamp", ["NA", "NASK"], 1, WEEKDAYS),
    ("vo-docent-18", "Ricardo Munthout", ["SK"], 1, ["monday", "tuesday", "wednesday", "thursday"]),
    ("vo-docent-19", "Bart Dijkstra", ["BV", "CKV"], 1, ["monday", "tuesday", "thursday", "friday"]),
    ("vo-docent-20", "Maarten Esdoornhorst", ["MU"], 2, ["monday", "wednesday", "friday"]),
    ("vo-docent-21", "Youssef El Idrissi", ["LO"], 1, WEEKDAYS),
    ("vo-docent-22", "Edwin Bremstein", ["LO"], 2, ["monday", "tuesday", "wednesday", "thursday"]),
]
TEACHER_BY_ID = {t[0]: t for t in TEACHERS}
# Who teaches a subject: the onderbouw (years 1 to 3) and the bovenbouw teacher.
SUBJECT_TEACHER = {
    "NE": ("vo-docent-02", "vo-docent-01"), "EN": ("vo-docent-04", "vo-docent-03"), "FA": ("vo-docent-05", "vo-docent-05"),
    "DU": ("vo-docent-06", "vo-docent-06"), "WI": ("vo-docent-08", "vo-docent-09"), "WA": ("vo-docent-09", "vo-docent-09"),
    "WB": ("vo-docent-07", "vo-docent-07"), "GS": ("vo-docent-11", "vo-docent-10"), "AK": ("vo-docent-12", "vo-docent-12"),
    "EC": ("vo-docent-14", "vo-docent-13"), "BE": ("vo-docent-14", "vo-docent-14"), "BI": ("vo-docent-16", "vo-docent-15"),
    "NASK": ("vo-docent-17", "vo-docent-17"), "NA": ("vo-docent-17", "vo-docent-17"), "SK": ("vo-docent-18", "vo-docent-18"),
    "MA": ("vo-docent-11", "vo-docent-11"), "CKV": ("vo-docent-19", "vo-docent-19"), "BV": ("vo-docent-19", "vo-docent-19"),
    "MU": ("vo-docent-20", "vo-docent-20"), "LO": ("vo-docent-22", "vo-docent-21"),
}
DESK = "vo-verzuim-01"
DECAAN = "vo-decaan-01"
DECAAN_VWO = "vo-decaan-02"
ZORG = "vo-zorgcoordinator-01"
EXAMSEC = "vo-examensecretaris-01"
TEAMLEIDER_OB = "vo-teamleider-01"
TEAMLEIDER_BB = "vo-teamleider-02"
ADMIN = "vo-administratie-01"


class Builder:
    """Collects objects per bucket and hands out uuids and slugs."""

    def __init__(self) -> None:
        self.buckets: dict[str, list[dict]] = {name: [] for name in SCHEMAS}
        self.counters: dict[str, int] = {name: 0 for name in SCHEMAS}

    def add(self, schema: str, fields: dict) -> dict:
        self.counters[schema] += 1
        n = self.counters[schema]
        number = SCHEMAS.index(schema) + 1
        obj = {
            "@self": {"configuration": "learniq", "register": "learniq", "schema": schema},
            "uuid": f"ee{SET_NUMBER}{number:04x}-0000-4000-8000-{n:012d}",
            "slug": f"{SET}-{schema}-{n:03d}",
        }
        obj.update(fields)
        if "tenant_id" not in obj:
            obj["tenant_id"] = TENANT
        self.buckets[schema].append(obj)
        return obj


def grade_lines(grades: list[dict], names_by_uuid: dict) -> list[str]:
    """The readable grade lines the server writes from subjectGrades
    (lib/Service/ReportCardGradeLines.php): the subject by its course name,
    else its curriculum plan name, and the period average with one decimal
    and a decimal comma, rounded half up as PHP's number_format() does."""
    lines = []
    for grade in grades:
        name = names_by_uuid.get(grade.get("courseId")) or names_by_uuid.get(grade.get("curriculumPlanId"))
        if not name:
            continue
        average = grade.get("periodAverage")
        if average is None:
            lines.append(name)
            continue
        rounded = Decimal(str(average)).quantize(Decimal("0.1"), rounding=ROUND_HALF_UP)
        lines.append(f"{name}: {rounded}".replace(".", ","))
    return lines


def stamp(day: dt.date, hour: int, minute: int) -> str:
    """A local Amsterdam timestamp with its offset, e.g. 2025-09-01T08:30:00+02:00."""
    return dt.datetime(day.year, day.month, day.day, hour, minute, tzinfo=AMS).isoformat()


def closed_days() -> set[dt.date]:
    off = set()
    for _name, start, end in HOLIDAYS:
        d = start
        while d <= end:
            off.add(d)
            d += dt.timedelta(days=1)
    return off | {d for d, _ in STUDY_DAYS}


def school_days() -> list[dt.date]:
    off = closed_days()
    days = []
    d = FIRST_DAY
    while d <= LAST_DAY:
        if d.weekday() < 5 and d not in off:
            days.append(d)
        d += dt.timedelta(days=1)
    return days


def week_days(start: dt.date, end: dt.date, days: list[dt.date]) -> list[dt.date]:
    return [d for d in days if start <= d <= end]


def toetsweek_slots(items: list[tuple[str, str, dict, tuple]]) -> list[list[str]]:
    """The subjects of one toetsweek per time slot. Options a pupil never takes
    together share a slot: wiskunde A and B, Frans and Duits."""
    slots: list[list[str]] = []
    for _c, s, _p, _w in items:
        partner = {"WB": "WA", "WA": "WB", "DU": "FA", "FA": "DU"}.get(s)
        shared = next((slot for slot in slots if partner in slot), None)
        if shared is not None:
            shared.append(s)
        else:
            slots.append([s])
    return slots


def dutch_date(day: dt.date) -> str:
    return f"{DAG[day.weekday()]} {day.day} {MAAND[day.month - 1]} {day.year}"


def weighted_average(entries: list[dict], weights: dict[str, float]) -> tuple[float, dict]:
    """Mirror GradeAggregationEngine::weightedAverage(): value and breakdown."""
    total = 0.0
    weight_sum = 0.0
    periods: dict[str, list[float]] = {}
    components: dict[str, dict] = {}
    for entry in entries:
        value = float(entry["value"])
        weight = float(weights[entry["componentId"]])
        total += value * weight
        weight_sum += weight
        acc = periods.setdefault(entry["period"], [0.0, 0.0])
        acc[0] += value * weight
        acc[1] += weight
        components[entry["componentId"]] = {"value": value, "weight": weight, "contribution": value * weight}
    breakdown = {
        "periods": {p: round(acc[0] / acc[1], 4) for p, acc in periods.items()},
        "components": components,
    }
    return round(total / weight_sum, 4), breakdown


def build() -> dict:
    return SchoolYear().build()


class SchoolYear:
    """One run of the secondary school set. The steps run in a fixed order and share one random
    generator, so every draw, and therefore the file, is the same on each run."""

    def class_days(self, name: str) -> list[dt.date]:
        return [d for d in self.days if d <= EXAM_LAST_DAY] if name in EXAM_CLASSES else self.days

    def day_minutes(self, name: str, day: dt.date) -> int:
        return self.class_by_name[name][6][day.weekday()] * LESSON

    def __init__(self) -> None:
        self.rng = random.Random(20250818)
        self.b = Builder()
        self.days = school_days()
        self.class_by_name = {c[0]: c for c in CLASSES}

    def build(self) -> dict:
        self.add_school_and_rooms()
        self.add_scale_and_courses()
        self.add_pupils()
        self.assign_subjects_and_teachers()
        self.add_curriculum_plans()
        self.add_programmes_and_classes()
        self.add_staff()
        self.add_enrolments()
        self.add_subject_teachers()
        self.add_report_periods()
        self.add_intake()
        self.add_profile_choices()
        self.add_timetable()
        self.add_bulk_change()
        self.add_hall_screen()
        self.add_elective_lessons()
        self.add_forecast()
        self.add_attendance_marks()
        self.add_attendance_summaries()
        self.add_test_week_grades()
        self.add_report_cards()
        self.add_care()
        self.add_standby_hours()
        self.add_lesson_notes()
        self.add_visibility_rules()
        self.add_story_layer()
        self.add_board_layer()
        stamp_subject_standing(self.b)
        return self.assemble()

    def add_school_and_rooms(self) -> None:
        """The school, its two locations and the rooms."""
        self.school = self.b.add("school", {"brin": "00X2", "name": "Zuiddrecht College", "pedagogicalConcept": "regular"})
        self.locations = {
            "hoofd": self.b.add("vestiging", {
                "schoolId": self.school["uuid"], "vestigingscode": "00X200", "onderwijslocatiecode": None,
                "name": "Hoofdgebouw", "street": "Vaartlaan 40", "postalCode": "0531 VL", "city": "Zuiddrecht",
            }),
            "onderbouw": self.b.add("vestiging", {
                "schoolId": self.school["uuid"], "vestigingscode": "00X201", "onderwijslocatiecode": "00X201-A",
                "name": "Onderbouwlocatie Varenhof", "street": "Varenhof 3", "postalCode": "0534 VH", "city": "Zuiddrecht",
            }),
        }
        self.rooms = {}
        for name, _lj, _stream, _size, loc, room, _hours in CLASSES:
            self.rooms[room] = self.b.add("room", {
                "name": f"Lokaal {room} ({CLASS_NAMES[name]})", "code": room, "capacity": 32, "kind": "classroom",
                "facilities": ["digibord", "chromebookkar"], "buildingCode": self.locations[loc]["vestigingscode"],
                "floor": room[1],
            })
        extra_rooms = [
            ("Practicumlokaal onderbouw", "O0.10", 30, "lab", ["zuurkast", "practicumtafels"], "onderbouw", "0"),
            ("Gymzaal onderbouw", "O-GYM", 35, "gym", ["kleedkamers"], "onderbouw", "0"),
            ("Practicumlokaal biologie", "H2.10", 30, "lab", ["microscopen", "practicumtafels"], "hoofd", "2"),
            ("Practicumlokaal natuurkunde", "H2.11", 30, "lab", ["practicumtafels", "meetopstellingen"], "hoofd", "2"),
            ("Practicumlokaal scheikunde", "H2.12", 30, "lab", ["zuurkast", "practicumtafels"], "hoofd", "2"),
            ("Gymzaal", "H-GYM", 35, "gym", ["kleedkamers", "klimwand"], "hoofd", "0"),
            ("Aula", "H0.01", 220, "auditorium", ["toetstafels", "geluidsinstallatie"], "hoofd", "0"),
            ("Mediatheek", "H1.20", 40, "other", ["studieplekken", "computers"], "hoofd", "1"),
        ]
        for rname, code, cap, kind, fac, loc, floor in extra_rooms:
            self.rooms[code] = self.b.add("room", {"name": rname, "code": code, "capacity": cap, "kind": kind, "facilities": fac,
                                                   "buildingCode": self.locations[loc]["vestigingscode"], "floor": floor})
        aula = self.rooms["H0.01"]

    def add_scale_and_courses(self) -> None:
        """The grade scale, the stream courses and a course per subject."""
        self.scale = self.b.add("grade-scale", {
            "name": "Cijfer 1 tot en met 10", "kind": "numeric", "min": 1, "max": 10, "passThreshold": 5.5,
            "roundingRule": "half-up-1dp", "lifecycle": "active",
            "bands": [
                {"bandId": "onvoldoende", "label": "Onvoldoende", "minValue": 1, "maxValue": 5.4, "pass": False},
                {"bandId": "voldoende", "label": "Voldoende", "minValue": 5.5, "maxValue": 10, "pass": True},
            ],
        })
        self.streams = {
            "hv": self.b.add("course", {"code": "VO-BHV", "name": "Brugklas havo/vwo", "name_nl": "Brugklas havo/vwo",
                                        "description": "Inschrijving in de gemengde brugklas havo/vwo (leerjaar 1).", "level": "vo",
                                        "language": "nl", "tags": ["voortgezet onderwijs", "onderbouw"], "lifecycle": "published"}),
            "havo": self.b.add("course", {"code": "VO-HAVO", "name": "Havo", "name_nl": "Havo",
                                          "description": "Inschrijving in de havo, leerjaar 2 tot en met 5.", "level": "vo",
                                          "language": "nl", "tags": ["voortgezet onderwijs", "havo"], "lifecycle": "published"}),
            "vwo": self.b.add("course", {"code": "VO-VWO", "name": "Vwo", "name_nl": "Vwo",
                                         "description": "Inschrijving in het vwo, leerjaar 2 tot en met 6.", "level": "vo",
                                         "language": "nl", "tags": ["voortgezet onderwijs", "vwo"], "lifecycle": "published"}),
        }
        self.courses = {}
        for code, (name, language, _offset) in SUBJECTS.items():
            self.courses[code] = self.b.add("course", {"code": f"VO-{code}", "name": name, "name_nl": name,
                                                       "description": f"Het vak {name.lower()} op havo en vwo.", "level": "vo",
                                                       "language": language, "tags": ["voortgezet onderwijs", "vak"],
                                                       "lifecycle": "published"})

        self.period_rows = [{"periodId": p[0], "label": p[1], "startDate": p[2].isoformat(), "endDate": p[3].isoformat()} for p in PERIODS]

    def age_on(self, p: dict, day: dt.date) -> int:
        b_ = p["birth"]
        return day.year - b_.year - ((day.month, day.day) < (b_.month, b_.day))

    def add_pupils(self) -> None:
        """The pupils per class, their families, guardians, profiles and packages."""
        self.pupils = []
        for name, leerjaar, stream, size, _loc, _room, _hours in CLASSES:
            for _ in range(size):
                boy = self.rng.random() < 0.5
                repeated = self.rng.random() < 0.08 and leerjaar > 1
                # Twelve on 1 October 2025 in leerjaar 1, one year older per leerjaar, and a year older again after a doublure.
                start = dt.date(2025 - (12 + leerjaar) - (1 if repeated else 0), 10, 1)
                birth = start + dt.timedelta(days=self.rng.randrange(365))
                ability = self.rng.gauss(0.35 if stream == "vwo" else 0.0, 0.9)
                pupil = {"class": name, "leerjaar": leerjaar, "stream": stream, "boy": boy, "birth": birth,
                         "given": self.rng.choice(BOYS if boy else GIRLS), "ability": ability, "punctual": self.rng.random(),
                         "repeated": repeated}
                if leerjaar >= 4:
                    profile = self.rng.choices(PROFILES, weights=PROFILE_WEIGHTS)[0]
                    pupil["profile"] = profile
                    pupil["package"] = list(self.rng.choice(PACKAGES[stream][profile]))
                    if stream == "vwo":
                        pupil["package"].insert(0, self.rng.choice(["FA", "DU"]))
                self.pupils.append(pupil)
        self.group_families()
        self.add_guardians()
        self.number_pupils()
        self.add_pupil_profiles()

    def group_families(self) -> None:
        """Families: siblings sit in different leerjaren."""
        by_leerjaar: dict[int, list[dict]] = {}
        for p in self.pupils:
            by_leerjaar.setdefault(p["leerjaar"], []).append(p)
        for pool in by_leerjaar.values():
            self.rng.shuffle(pool)
        self.families = []
        while any(by_leerjaar.values()):
            size = self.rng.choices([1, 2, 3], weights=[72, 25, 3])[0]
            open_years = [lj for lj, pool in by_leerjaar.items() if pool]
            chosen = self.rng.sample(open_years, min(size, len(open_years)))
            self.families.append([by_leerjaar[lj].pop() for lj in chosen])

    def add_guardians(self) -> None:
        """A surname, an address and one or two guardians per family, copied onto its children."""
        guardian_counter = 0
        used_names = set()
        for index, kids in enumerate(self.families):
            while True:
                surname = self.rng.choice(SURNAME_HEAD) + self.rng.choice(SURNAME_TAIL)
                if surname not in used_names or len(used_names) > 270:
                    used_names.add(surname)
                    break
            address = {"street": self.rng.choice(STREETS), "houseNumber": str(self.rng.randint(1, 160)),
                       "postalCode": f"05{self.rng.randint(30, 49)} {self.rng.choice('ABDEGHKLMNPRSTWZ')}{self.rng.choice('ABDEGHKLMNPRSTWZ')}",
                       "city": "Zuiddrecht", "country": "NL"}
            single = self.rng.random() < 0.2
            guardians = []
            for g in range(1 if single else 2):
                guardian_counter += 1
                female = (g == 0) if not single else self.rng.random() < 0.75
                guardians.append(self.b.add("learner-profile", {
                    "ncUserId": f"vo-ouder-{guardian_counter:03d}",
                    "givenName": self.rng.choice(ADULT_F if female else ADULT_M),
                    "familyName": surname,
                    "roles": ["parent"],
                    "hasParentalAuthority": True,
                    "address": address,
                    "parentIds": [], "guardianRefs": [], "emergencyContacts": [],
                    "lifecycle": "active",
                }))
            for kid in kids:
                kid["family"] = index
                kid["surname"] = surname
                kid["address"] = address
                kid["guardians"] = guardians

    def number_pupils(self) -> None:
        """Guardians are all added above; pupils follow in class order, numbered, with their enrolment dates."""
        year_start = {0: dt.date(2025, 8, 18), 1: dt.date(2024, 8, 19), 2: dt.date(2023, 8, 21), 3: dt.date(2022, 8, 22),
                      4: dt.date(2021, 8, 23), 5: dt.date(2020, 8, 17), 6: dt.date(2019, 8, 19)}
        class_order = [c[0] for c in CLASSES]
        self.pupils.sort(key=lambda p: (class_order.index(p["class"]), p["surname"], p["given"], p["birth"]))
        # Three pupils joined during the year: a move in 2V1, one in 3H1, and an opstromer in 4H1 on the first day.
        latecomers = {"2V1": dt.date(2026, 1, 5), "3H1": dt.date(2025, 12, 1)}
        for n, p in enumerate(self.pupils, start=1):
            p["nc"] = f"vo-leerling-{n:03d}"
            first_year = year_start[p["leerjaar"] - 1 + (1 if p["repeated"] else 0)]
            p["enrolled"] = first_year
            p["moved_in"] = False
        for cname, joined in latecomers.items():
            joiner = [p for p in self.pupils if p["class"] == cname][-1]
            joiner["enrolled"] = joined
            joiner["moved_in"] = True
        self.opstromer = [p for p in self.pupils if p["class"] == "4H1"][-1]
        self.opstromer["enrolled"] = FIRST_DAY
        self.opstromer["moved_in"] = True

    def add_pupil_profiles(self) -> None:
        """A learner profile per pupil."""
        for p in self.pupils:
            emergency = []
            if self.rng.random() < 0.3:
                emergency = [{"name": ("Oma " if self.rng.random() < 0.6 else "Opa ") + p["surname"], "relationship": "grootouder",
                              "phone": f"06-0000{self.rng.randint(1000, 9999)}", "priority": 1}]
            consent = {k: (None if self.rng.random() < 0.08 else self.rng.random() < 0.75) for k in ["website", "socialMedia", "schoolgids", "classPhoto", "video"]}
            p["profile_obj"] = self.b.add("learner-profile", {
                "ncUserId": p["nc"],
                "givenName": p["given"],
                "familyName": p["surname"],
                "birthDate": p["birth"].isoformat(),
                "schoolId": self.school["uuid"],
                "roles": ["learner"],
                "parentIds": [g["ncUserId"] for g in p["guardians"]],
                "guardianRefs": [g["uuid"] for g in p["guardians"]],
                "address": p["address"],
                "emergencyContacts": emergency,
                "allergies": (["noten"] if self.rng.random() < 0.04 else None),
                "medicalConditions": (["astma"] if self.rng.random() < 0.03 else (["diabetes type 1"] if self.rng.random() < 0.01 else None)),
                "beeldmateriaalConsent": consent,
                "lifecycle": "active",
            })

    def subjects_of(self, p: dict) -> list[str]:
        if p["leerjaar"] <= 3:
            return list(ONDERBOUW_SUBJECTS[p["leerjaar"]])
        common = COMMON[(p["stream"], p["leerjaar"])]
        if p["class"] in EXAM_CLASSES:
            common = [c for c in common if c != "LO"]
        return common + [s for s in p["package"] if s not in common]

    def teacher_for(self, cname: str, subject: str) -> str:
        onder, boven = SUBJECT_TEACHER[subject]
        return onder if self.class_by_name[cname][1] <= 3 else boven

    def assign_subjects_and_teachers(self) -> None:
        """The subjects per pupil and the teachers per class."""
        for p in self.pupils:
            p["subjects"] = self.subjects_of(p)
        self.class_subjects: dict[str, list[str]] = {}
        for name, *_rest in CLASSES:
            taught = []
            for p in self.pupils:
                if p["class"] == name:
                    for s in p["subjects"]:
                        if s not in taught:
                            taught.append(s)
            if name in EXAM_CLASSES:
                taught.append("LO")
            self.class_subjects[name] = sorted(taught, key=list(SUBJECTS).index)

        self.class_teachers: dict[str, list[str]] = {}
        for name, *_rest in CLASSES:
            teachers = [MENTORS[name]]
            for s in self.class_subjects[name]:
                t = self.teacher_for(name, s)
                if t not in teachers:
                    teachers.append(t)
            assert MENTORS[name] in [self.teacher_for(name, s) for s in self.class_subjects[name]], name + " mentor teaches the class"
            self.class_teachers[name] = teachers

    def add_curriculum_plans(self) -> None:
        """The curriculum plans."""
        self.plans = {}
        for code, (name, _lang, _o) in SUBJECTS.items():
            self.plans[code] = self.b.add("curriculum-plan", {
                "name": f"Toetsplan {name.lower()}, {YEAR}", "kind": "generic", "formula": "weighted-average",
                "requiredCourseIds": [self.courses[code]["uuid"]], "electiveCourseIds": [], "gradeScaleId": self.scale["uuid"],
                "components": [{"componentId": f"tw{n}", "label": f"Toetsweek periode {n}", "weight": 1, "period": str(n),
                                "kind": "assessment"} for n in (1, 2, 3)],
                "passRules": [{"componentId": None, "minValue": 5.5}],
                "periods": self.period_rows, "lifecycle": "published",
            })
        pta_weights = {"se1": 2, "se2": 3, "se3": 3}
        self.pta = {}
        for cname, label in EXAM_CLASSES.items():
            for code in self.class_subjects[cname]:
                if code == "LO":
                    continue
                name = SUBJECTS[code][0]
                self.pta[(cname, code)] = self.b.add("curriculum-plan", {
                    "name": f"PTA {label} {name.lower()}, {YEAR}", "kind": "pta", "formula": "weighted-average",
                    "requiredCourseIds": [self.courses[code]["uuid"]], "electiveCourseIds": [], "gradeScaleId": self.scale["uuid"],
                    "components": [
                        {"componentId": "se1", "label": "SE1, schriftelijke toets in toetsweek 1", "weight": pta_weights["se1"], "period": "1", "kind": "assessment"},
                        {"componentId": "se2", "label": "SE2, schriftelijke toets in toetsweek 2", "weight": pta_weights["se2"], "period": "2", "kind": "assessment"},
                        {"componentId": "se3", "label": "SE3, schriftelijke toets in de SE-week voor Pasen", "weight": pta_weights["se3"], "period": "3", "kind": "assessment"},
                    ],
                    "passRules": [{"componentId": None, "minValue": 5.5}],
                    "periods": self.period_rows, "lifecycle": "published",
                })
        self.package_plans = {}
        for stream, label in (("havo", "havo 4 en 5"), ("vwo", "vwo 4 tot en met 6")):
            low, high = PACKAGE_RULES[stream]
            self.package_plans[stream] = self.b.add("curriculum-plan", {
                "name": f"Vakkenpakket {label}, profielkeuze voor {NEXT_YEAR}", "kind": "generic", "formula": "weighted-average",
                "requiredCourseIds": [self.courses[c]["uuid"] for c in ["NE", "EN", "MA", "CKV", "LO"]],
                "electiveCourseIds": [self.courses[c]["uuid"] for c in ELECTIVES], "gradeScaleId": self.scale["uuid"],
                "electiveRules": {"minElectives": low, "maxElectives": high, "mandatoryCombinations": [],
                                  "mutuallyExclusive": [[self.courses["WA"]["uuid"], self.courses["WB"]["uuid"]]], "capacityByCourseId": None},
                "passRules": [], "periods": [], "lifecycle": "published",
            })

    def add_programmes_and_classes(self) -> None:
        """The programmes and a cohort per class."""
        self.programmes = {
            "hv": self.b.add("programme", {"name": "Brugklas havo/vwo", "code": "BHV", "level": "vo",
                                           "description": "Het eerste leerjaar voor leerlingen met een havo- of vwo-advies.",
                                           "courseIds": [self.courses[c]["uuid"] for c in ONDERBOUW_SUBJECTS[1]], "lifecycle": "published"}),
            "havo": self.b.add("programme", {"name": "Havo", "code": "HAVO", "level": "vo",
                                             "description": "Hoger algemeen voortgezet onderwijs, leerjaar 2 tot en met 5, met een profiel in de bovenbouw.",
                                             "curriculumPlanId": self.package_plans["havo"]["uuid"],
                                             "courseIds": [self.courses[c]["uuid"] for c in SUBJECTS if c != "MU"], "lifecycle": "published"}),
            "vwo": self.b.add("programme", {"name": "Vwo", "code": "VWO", "level": "vo",
                                            "description": "Voorbereidend wetenschappelijk onderwijs, leerjaar 2 tot en met 6, met een profiel in de bovenbouw.",
                                            "curriculumPlanId": self.package_plans["vwo"]["uuid"],
                                            "courseIds": [self.courses[c]["uuid"] for c in SUBJECTS if c != "MU"], "lifecycle": "published"}),
        }
        notes_by_class = {
            "1HV1": "Gemengde brugklas havo/vwo; de mentor geeft ook Nederlands. Na periode 2 volgt het determinatieadvies.",
            "3H1": "Profielkeuzejaar: de decaan geeft in februari een voorlichting en houdt keuzegesprekken.",
            "3V1": "Profielkeuzejaar: de decaan geeft in februari een voorlichting en houdt keuzegesprekken.",
            "5H1": "Examenklas havo: laatste lesdag 17 april 2026, het centraal examen begint op 7 mei.",
            "6V1": "Examenklas vwo: laatste lesdag 17 april 2026, het centraal examen begint op 7 mei.",
        }
        self.cohorts = {}
        for name, leerjaar, stream, _size, loc, room, _hours in CLASSES:
            mentor = MENTORS[name]
            self.cohorts[name] = self.b.add("cohort", {
                "name": CLASS_NAMES[name], "programmeId": self.programmes[stream]["uuid"], "courseId": self.streams[stream]["uuid"],
                "teacherIds": self.class_teachers[name],
                "learnerIds": [p["nc"] for p in self.pupils if p["class"] == name],
                "period": "Schooljaar", "academicYear": YEAR, "lifecycle": "active", "locationId": self.locations[loc]["uuid"],
                "teacherAssignments": [{"teacherId": mentor, "role": "primary", "days": list(TEACHER_BY_ID[mentor][4])}],
                "notes": notes_by_class.get(name), "kind": "teaching", "programmeYear": leerjaar,
            })
            self.cohorts[name]["_room"] = self.rooms[room]

    def add_staff(self) -> None:
        """The staff."""
        mentors = set(MENTORS.values())
        staff_rows = [
            ("vo-rector-01", "Anouk Tijmdal", ["administrator"], ["rector"], WEEKDAYS),
            (TEAMLEIDER_OB, "Hasan Kreekveld", ["coordinator"], ["teamleider onderbouw"], WEEKDAYS),
            (TEAMLEIDER_BB, "Jeroen Smit", ["coordinator"], ["teamleider bovenbouw"], WEEKDAYS),
            (DECAAN, "Marloes Peters", ["coordinator", "teacher"], ["decaan", "loopbaanoriëntatie en -begeleiding"], ["monday", "tuesday", "thursday", "friday"]),
            (ZORG, "Anouk Visser", ["coordinator"], ["zorgcoördinator", "orthopedagoog"], ["monday", "tuesday", "wednesday", "thursday"]),
            (DESK, "Wendy Vlashof", ["administrator"], ["verzuimcoördinator"], WEEKDAYS),
            (EXAMSEC, "Erik Roggebrink", ["administrator"], ["examensecretaris"], ["monday", "tuesday", "wednesday", "thursday"]),
            (ADMIN, "Hatice Kamilleveld", ["administrator"], ["leerlingadministratie"], ["monday", "wednesday", "thursday", "friday"]),
            ("vo-toa-01", "Sander Hopkamp", ["teaching-assistant"], ["technisch onderwijsassistent"], WEEKDAYS),
            ("vo-concierge-01", "Dennis Klaverhout", ["support-staff"], ["BHV", "EHBO"], WEEKDAYS),
        ]
        for tid, tname, subjects, degree, work in TEACHERS:
            graad = "eerstegraads" if degree == 1 else "tweedegraads"
            quals = [f"{graad} bevoegdheid {SUBJECTS[s][0].lower()}" for s in subjects if s not in ("WA", "WB", "NASK")]
            roles = ["teacher", "mentor"] if tid in mentors else ["teacher"]
            staff_rows.append((tid, tname, roles, quals, work))
        # The vwo decaan, also deputy exam secretary, carries the function tags of
        # staff-role-vocabulary-extension (a tag describes the job and grants no
        # access). Appended after the teachers so no earlier staff uuid moves.
        staff_rows.append((DECAAN_VWO, "Karin Beukendaal", ["teacher", "career-counsellor", "exam-secretary"],
                           ["tweedegraads bevoegdheid economie", "LOB-coördinator", "plaatsvervangend examensecretaris"],
                           ["monday", "tuesday", "thursday"]))
        staff_by_id = {}
        for nc, sname, roles, qual, work in staff_rows:
            staff_by_id[nc] = self.b.add("staff", {"name": sname, "ncUserId": nc, "roles": roles, "qualifications": qual,
                                                   "workingDays": list(work)})

    def add_enrolments(self) -> None:
        """Every pupil enrolled in their class."""
        by_date = sorted(self.pupils, key=lambda p: (p["enrolled"], p["nc"]))
        for volgnummer, p in enumerate(by_date, start=1):
            p["volgnummer"] = volgnummer
        for p in self.pupils:
            cohort = self.cohorts[p["class"]]
            p["enrolment"] = self.b.add("enrolment", {
                "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"], "courseId": self.streams[p["stream"]]["uuid"],
                "source": "admission", "cohortId": cohort["uuid"], "lifecycle": "active",
                "inschrijvingDate": p["enrolled"].isoformat(), "volgnummer": p["volgnummer"],
                "locationId": cohort["locationId"], "leerjaar": p["leerjaar"],
            })

    def add_subject_teachers(self) -> None:
        """The subject teachers per class."""
        for name, *_rest in CLASSES:
            for s in self.class_subjects[name]:
                self.b.add("subjectteacherassignment", {"cohortId": self.cohorts[name]["uuid"], "courseId": self.courses[s]["uuid"],
                                                        "teacherId": self.teacher_for(name, s)})

    def add_report_periods(self) -> None:
        """The report periods."""
        self.periods = []
        self.all_plans = list(self.plans.values()) + list(self.pta.values())
        for code, label, start, end in PERIODS:
            self.periods.append(self.b.add("report-period", {
                "name": label, "academicYear": YEAR, "periodCode": code, "startDate": start.isoformat(), "endDate": end.isoformat(),
                "curriculumPlanIds": [plan["uuid"] for plan in self.all_plans],
                "cohortIds": [c["uuid"] for c in self.cohorts.values()],
                "lockDate": stamp(end + dt.timedelta(days=7), 17, 0), "attendanceIncluded": True, "lifecycle": "composed",
                "holidays": [{"name": h[0], "startDate": h[1].isoformat(), "endDate": h[2].isoformat()} for h in HOLIDAYS if start <= h[1] <= end],
                "studyDays": [{"date": s[0].isoformat(), "description": s[1]} for s in STUDY_DAYS if start <= s[0] <= end],
            }))

    def add_intake(self) -> None:
        """Intake: last year's converted applications and this year's round."""
        brugklas = [p for p in self.pupils if p["leerjaar"] == 1]
        past_round = self.b.add("admissions-round", {
            "name": "Aanmelding brugklas havo/vwo 2025-2026", "kind": "vo-schooladvies-doorstroomtoets",
            "programmeId": self.programmes["hv"]["uuid"], "level": "vo", "academicYear": YEAR,
            "applicationDeadline": "2025-03-14", "mandatoryIntake": False, "capacity": 60, "lifecycle": "archived",
        })
        next_round = self.b.add("admissions-round", {
            "name": "Aanmelding brugklas havo/vwo 2026-2027", "kind": "vo-schooladvies-doorstroomtoets",
            "programmeId": self.programmes["hv"]["uuid"], "level": "vo", "academicYear": NEXT_YEAR,
            "applicationDeadline": "2026-03-13", "mandatoryIntake": False, "capacity": 56, "lifecycle": "closed",
        })
        # The one advies the school received in reverse: raised from havo to vwo after the doorstroomtoets.
        self.advies_pupil = next(p for p in brugklas if p["class"] == "1HV1" and p["ability"] > 0.6 and not p["moved_in"])
        for p in brugklas:
            advice = "vwo" if p["ability"] > 0.25 else "havo"
            test_level = advice
            adjusted = None
            motivation = None
            if p is self.advies_pupil:
                advice, test_level, adjusted = "havo", "vwo", "vwo"
                motivation = "De doorstroomtoets kwam hoger uit dan het voorlopige advies; na heroverweging is het advies bijgesteld naar vwo."
            guardian = p["guardians"][0]
            submitted = dt.date(2025, 3, 3) + dt.timedelta(days=self.rng.randrange(10))
            p["admission"] = self.b.add("admission", {
                "applicantGivenName": p["given"], "applicantFamilyName": p["surname"], "applicantBirthDate": p["birth"].isoformat(),
                "priorSchool": self.rng.choice(PRIOR_SCHOOLS), "admissionsRoundId": past_round["uuid"], "programmeId": self.programmes["hv"]["uuid"],
                "guardianId": guardian["ncUserId"], "guardianRef": guardian["uuid"], "guardianGivenName": guardian["givenName"],
                "guardianFamilyName": guardian["familyName"], "submittedAuthLevel": "substantial",
                "schoolAdviceLevel": advice, "progressionTestLevel": test_level, "schoolAdviceAdjustedLevel": adjusted,
                "adjustmentMotivation": motivation, "decisionType": "placed", "decisionReason": "Advies past bij de brugklas havo/vwo.",
                "decidedBy": TEAMLEIDER_OB, "decidedAt": stamp(dt.date(2025, 4, 28), 10, 0),
                "convertedLearnerProfileId": p["profile_obj"]["uuid"], "convertedEnrolmentIds": [p["enrolment"]["uuid"]],
                "submittedAt": stamp(submitted, 19, 30), "lifecycle": "converted",
            })
        for i in range(18):
            boy = self.rng.random() < 0.5
            given = self.rng.choice(BOYS if boy else GIRLS)
            surname = self.rng.choice(SURNAME_HEAD) + self.rng.choice(SURNAME_TAIL)
            advice = self.rng.choice(["havo", "havo", "vwo", "vwo", "vwo"])
            test_level = advice if self.rng.random() < 0.8 else ("vwo" if advice == "havo" else "havo")
            adjusted = "vwo" if advice == "havo" and test_level == "vwo" else None
            decision, lifecycle, reason = "placed", "placed", "Advies past bij de brugklas havo/vwo."
            if i == 7:
                advice, test_level, adjusted = "vmbo-gt", "vmbo-gt", None
                decision, lifecycle = "rejected", "rejected"
                reason = "Het advies vmbo-gt past niet bij een havo/vwo-school; de ouders zijn gewezen op scholen met vmbo in de regio."
            elif i >= 16:
                decision, lifecycle, reason = "waitlisted", "waitlisted", "De brugklas is vol; de leerling staat op de wachtlijst."
            submitted = dt.date(2026, 3, 2) + dt.timedelta(days=self.rng.randrange(10))
            self.b.add("admission", {
                "applicantGivenName": given, "applicantFamilyName": surname,
                "applicantBirthDate": (dt.date(2013, 10, 1) + dt.timedelta(days=self.rng.randrange(365))).isoformat(),
                "priorSchool": self.rng.choice(PRIOR_SCHOOLS), "admissionsRoundId": next_round["uuid"], "programmeId": self.programmes["hv"]["uuid"],
                "guardianGivenName": self.rng.choice(ADULT_F + ADULT_M), "guardianFamilyName": surname,
                "guardianPhone": f"06-0000{self.rng.randint(1000, 9999)}", "submittedAuthLevel": "substantial",
                "schoolAdviceLevel": advice, "progressionTestLevel": test_level, "schoolAdviceAdjustedLevel": adjusted,
                "adjustmentMotivation": ("Doorstroomtoets hoger dan het advies; de basisschool heeft het advies bijgesteld." if adjusted else None),
                "decisionType": decision, "decisionReason": reason, "decidedBy": TEAMLEIDER_OB,
                "decidedAt": stamp(dt.date(2026, 4, 14), 11, 0), "submittedAt": stamp(submitted, 20, 0), "lifecycle": lifecycle,
            })
        self.b.add("school-advies", {
            "learnerId": self.advies_pupil["nc"], "academicYear": "2024-2025",
            "voorlopigAdviesLevel": "havo", "voorlopigAdviesDate": "2025-01-24", "voorlopigDeadline": "2025-01-31",
            "doorstroomtoetsResultLevel": "vwo", "doorstroomtoetsResultDate": "2025-03-21",
            "definitiefAdviesLevel": "vwo", "definitiefAdviesDate": "2025-04-18", "definitiefDeadline": "2025-04-24",
            "heroverwegingMotivation": "De doorstroomtoets kwam hoger uit dan het voorlopige advies; na heroverweging is het advies bijgesteld naar vwo.",
            "dataExchangeJobId": None, "lifecycle": "definitief",
        })

    def add_profile_choices(self) -> None:
        """The profielkeuze in leerjaar 3."""
        self.choosers = [p for p in self.pupils if p["leerjaar"] == 3]
        self.revise_mutual = next(p for p in self.choosers if p["stream"] == "havo" and not p["moved_in"])
        self.revise_short = next(p for p in self.choosers if p["stream"] == "vwo")
        waiting = [p for p in self.choosers if p is not self.revise_mutual and p is not self.revise_short][-3:]
        for p in self.choosers:
            weights = [20, 35, 25, 20] if p["ability"] < 0.3 else [15, 30, 27, 28]
            profile = self.rng.choices(PROFILES, weights=weights)[0]
            package = list(self.rng.choice(PACKAGES[p["stream"]][profile]))
            if p["stream"] == "vwo":
                package.insert(0, self.rng.choice(["FA", "DU"]))
            errors: list[str] = []
            lifecycle = "approved"
            if p is self.revise_mutual:
                package = ["EC", "WA", "WB", "GS"]
                errors = [f"Mutually exclusive courses selected together: {self.courses['WA']['uuid']}, {self.courses['WB']['uuid']}."]
                lifecycle = "needs-revision"
            elif p is self.revise_short:
                package = package[1:]
                errors = [f"At least {PACKAGE_RULES['vwo'][0]} elective(s) required (selected {len(package)})."]
                lifecycle = "needs-revision"
            elif p in waiting:
                lifecycle = "validated"
            p["choice_profile"] = profile
            p["choice_package"] = package
            p["choice_state"] = lifecycle
            guardian = p["guardians"][0]
            p["choice"] = self.b.add("subject-choice", {
                "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"], "curriculumPlanId": self.package_plans[p["stream"]]["uuid"],
                "programmeId": self.programmes[p["stream"]]["uuid"], "academicYear": NEXT_YEAR,
                "selectedElectiveCourseIds": [self.courses[c]["uuid"] for c in package],
                "guardianConsentGiven": True, "guardianConsentBy": guardian["ncUserId"], "guardianConsentByRef": guardian["uuid"],
                "validationErrors": errors, "lifecycle": lifecycle,
            })

    def add_timetable(self) -> None:
        """The timetable: a school day per class."""
        self.sessions: dict[tuple[str, dt.date], dict] = {}
        toets_days = set()
        for weeks in (TOETSWEKEN, SE_WEKEN):
            for start, end in weeks.values():
                toets_days |= set(week_days(start, end, self.days))
        for name, *_rest in CLASSES:
            cohort = self.cohorts[name]
            room = cohort["_room"]
            for day in self.class_days(name):
                hours = self.class_by_name[name][6][day.weekday()]
                end_h, end_m = BELL[hours - 1][1]
                in_toetsweek = (name in EXAM_CLASSES and any(s <= day <= e for s, e in SE_WEKEN.values())) or \
                    (name not in EXAM_CLASSES and any(s <= day <= e for s, e in TOETSWEKEN.values()))
                label = ", toetsweek, " if in_toetsweek else ", "
                self.sessions[(name, day)] = self.b.add("session", {
                    "cohortId": cohort["uuid"], "courseId": self.streams[self.class_by_name[name][2]]["uuid"],
                    "title": f"{CLASS_NAMES[name]}{label}{dutch_date(day)}",
                    "startsAt": stamp(day, 8, 30), "endsAt": stamp(day, end_h, end_m),
                    "location": room["name"], "roomId": room["uuid"], "lifecycle": "completed",
                })

    def add_bulk_change(self) -> None:
        """One change applied to several weeks (timetabling-bulk-change-weeks)."""
        # Lokaal H1.03 gets a new digibord on three Tuesdays in March, so 4H1 moves to the
        # mediatheek for those days in one batch: one message to the class and its parents.
        moved_days = [d for d in self.class_days("4H1") if d.weekday() == 1 and d.month == 3][:3]
        batch_uuid = f"ee{SET_NUMBER}{SCHEMAS.index('session-change-batch') + 1:04x}-0000-4000-8000-{1:012d}"
        mediatheek = self.rooms["H1.20"]
        for day in moved_days:
            self.sessions[("4H1", day)].update({
                "roomId": mediatheek["uuid"], "location": mediatheek["name"], "changeBatchId": batch_uuid,
                "changeReasonKind": "room-unavailable", "changeReason": "Nieuw digibord in H1.03",
            })
        class_4h1 = [p for p in self.pupils if p["class"] == "4H1"]
        batch = self.b.add("session-change-batch", {
            "kind": "room", "sessionIds": [self.sessions[("4H1", d)]["uuid"] for d in moved_days], "roomId": mediatheek["uuid"],
            "changeReasonKind": "room-unavailable", "changeReason": "Nieuw digibord in H1.03",
            "results": [{"sessionId": self.sessions[("4H1", d)]["uuid"], "startsAt": self.sessions[("4H1", d)]["startsAt"],
                         "outcome": "applied", "reason": None} for d in moved_days],
            "appliedCount": len(moved_days),
            "lessonDates": ", ".join(f"{d.day}-{d.month}-{d.year}" for d in moved_days),
            "affectedLearnerIds": [p["nc"] for p in class_4h1],
            "affectedParentIds": sorted({g["ncUserId"] for p in class_4h1 for g in p["guardians"]}),
            "madeBy": TEAMLEIDER_BB,
        })
        assert batch["uuid"] == batch_uuid

    def add_hall_screen(self) -> None:
        """The hall screen of the main building (timetabling-display-screens)."""
        # The address is created on first use from the screen's page, so no token is seeded.
        self.b.add("display-screen", {
            "name": "Aula gebouw A", "vestigingId": self.locations["hoofd"]["uuid"], "roomIds": [], "cohortIds": [],
            "shows": "today", "showTeacherCodes": True, "status": "active",
        })

    def add_elective_lessons(self) -> None:
        """Keuzewerktijd wiskunde (timetabling-elective-lesson-signup)."""
        # Four Thursday lessons for havo 4 and 5, 24 places, sign-up from 7 days to 12 hours
        # before each lesson. Eleven pupils signed up for the first; one more was placed by
        # the teamleider after the deadline and one withdrew. The school year is over, so
        # the offer is closed.
        thursdays = [d for d in self.class_days("4H1") if d.weekday() == 3 and d.month == 2][:4]
        offer = self.b.add("elective-offer", {
            "name": "Keuzewerktijd wiskunde", "description": "Extra wiskunde op donderdag voor havo 4 en 5, met een docent erbij.",
            "sessionIds": [self.sessions[("4H1", d)]["uuid"] for d in thursdays], "timetableSessionRefs": [],
            "capacityPerLesson": 24, "eligibleCohortIds": [self.cohorts["4H1"]["uuid"], self.cohorts["5H1"]["uuid"]],
            "windowMode": "relative", "opensDaysBefore": 7, "closesHoursBefore": 12, "lifecycle": "closed",
        })
        first = self.sessions[("4H1", thursdays[0])]["uuid"]
        havo_upper = [p for p in self.pupils if p["class"] in ("4H1", "5H1")]
        for i, p in enumerate(havo_upper[:13]):
            status, made_by, via = "signed-up", p["nc"], "learner"
            if i == 11:
                status, made_by, via = "placed", TEAMLEIDER_BB, "coordinator"
            elif i == 12:
                status = "withdrawn"
            self.b.add("elective-sign-up", {
                "offerId": offer["uuid"], "sessionId": first, "timetableSessionRef": None, "learnerId": p["nc"],
                "status": status, "madeBy": made_by, "madeVia": via,
            })

    def add_forecast(self) -> None:
        """Next year's forecast (timetabling-enrolment-forecast)."""
        # A spring scenario for 2026-2027: progression rates for havo 3 to 5 and vwo 3 to 6,
        # and 140 expected in the brugklas. The subject choices of havo 3 above give the
        # subject table counted and estimated figures. Computed on first use, not seeded.
        rates = []
        for stream, years in (("havo", (3, 4, 5)), ("vwo", (3, 4, 5, 6))):
            for lj in years:
                final = lj == years[-1]
                up, repeat = (0.92, 0.0) if final else (0.88, 0.07)
                rates.append({"programmeId": self.programmes[stream]["uuid"], "programmeYear": lj,
                              "upRate": up, "repeatRate": repeat, "leaveRate": round(1 - up - repeat, 2)})
        self.b.add("enrolment-forecast", {
            "name": "Voorjaarsprognose 2026-2027", "targetYear": NEXT_YEAR, "rates": rates,
            "intake": [{"programmeId": self.programmes["hv"]["uuid"], "expected": 140}],
            "targetGroupSize": 28, "result": None, "lifecycle": "draft",
        })

        # First-hour teacher per class per weekday: a teacher of that class who works that day.
        self.first_hour: dict[tuple[str, int], list[str]] = {}
        for name, *_rest in CLASSES:
            for wd in range(5):
                on_duty = [t for t in self.class_teachers[name] if t in TEACHER_BY_ID and WEEKDAYS[wd] in TEACHER_BY_ID[t][4]]
                assert on_duty, f"{name} has a teacher on {WEEKDAYS[wd]}"
                self.first_hour[(name, wd)] = on_duty

    def excuse(self, p: dict, first: dt.date, last: dt.date, reason: str, kind: str, lifecycle: str, submitted: dt.date,
               note: str | None) -> dict:
        adult = self.age_on(p, first) >= 18
        submitter = p["profile_obj"] if adult else p["guardians"][0]
        return self.b.add("excuse-request", {
            "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"],
            "submittedBy": submitter["ncUserId"], "submittedByRef": submitter["uuid"],
            "dateFrom": first.isoformat(), "dateTo": last.isoformat(), "reason": reason, "reasonKind": kind,
            "submittedAuthLevel": "basic", "decidedBy": DESK, "decidedAt": stamp(submitted, 10, 15),
            "decisionNote": note, "lifecycle": lifecycle,
        })

    def unexcused_flag(self, p: dict, window: tuple[dt.date, dt.date], lifecycle: str, interventions: list[dict]) -> None:
        rows = [r for r in self.records_by_pupil[p["nc"]] if r["status"] == "absent-unexcused" and window[0] <= r["_day"] <= window[1]]
        minutes = sum(self.day_minutes(p["class"], r["_day"]) for r in rows)
        self.b.add("attendance-flag", {
            "learnerId": p["nc"], "attendanceThresholdId": self.leerplicht["uuid"], "cohortId": self.cohorts[p["class"]]["uuid"],
            "windowStart": window[0].isoformat(), "windowEnd": window[1].isoformat(),
            "metricValue": round(minutes / 60, 2), "breachingRecordIds": [r["uuid"] for r in rows],
            "mentorId": MENTORS[p["class"]], "flagKind": "signal-verzuim", "lifecycle": lifecycle,
            "interventions": interventions,
        })

    def add_attendance_marks(self) -> None:
        """Attendance marks, for the exceptions only."""
        self.marks: dict[str, dict[dt.date, tuple[str, str, int, str]]] = {}
        for p in self.pupils:
            self.marks[p["nc"]] = self.pupil_marks(p)

        self.excuses: dict[tuple[str, dt.date], dict] = {}
        self.mark_refused_leave()
        self.mark_suikerfeest()
        self.mark_leerplicht_case_a()
        self.mark_leerplicht_case_b()
        self.mark_often_ill()
        self.add_portal_excuses()
        self.add_attendance_records()
        self.add_attendance_flags()

    def pupil_marks(self, p: dict) -> dict[dt.date, tuple[str, str, int, str]]:
        """One pupil's illness spells, appointments, late arrivals and, from leerjaar 4, an unexcused day."""
        own = [d for d in self.class_days(p["class"]) if d >= p["enrolled"]]
        pupil_marks: dict[dt.date, tuple[str, str, int, str]] = {}
        for _ in range(min(5, max(0, int(self.rng.gauss(1.7, 1.2))))):
            winter = [d for d in own if d.month in (11, 12, 1, 2, 3)]
            start = self.rng.choice(winter if winter and self.rng.random() < 0.65 else own)
            length = self.rng.choices([1, 2, 3, 4, 5], weights=[35, 30, 18, 10, 7])[0]
            i = own.index(start)
            for d in own[i:i + length]:
                who = "leerling (18+)" if self.age_on(p, d) >= 18 else "ouder"
                pupil_marks[d] = ("absent-excused", f"Ziek gemeld door {who}", 0, DESK)
        for _ in range(self.rng.choices([0, 1, 2], weights=[55, 35, 10])[0]):
            d = self.rng.choice(own)
            if d not in pupil_marks:
                pupil_marks[d] = ("left-early", self.rng.choice(["Tandarts", "Orthodontist", "Huisarts", "Fysiotherapeut"]),
                                  self.day_minutes(p["class"], d) - 2 * LESSON, DESK)
        lates = self.rng.choices([0, 1, 2, 3, 5, 9], weights=[40, 27, 15, 9, 6, 3])[0] if p["punctual"] < 0.9 else 0
        for _ in range(lates):
            d = self.rng.choice(own)
            if d not in pupil_marks:
                late_by = self.rng.choice([5, 10, 15, 20])
                teacher = self.rng.choice(self.first_hour[(p["class"], d.weekday())])
                pupil_marks[d] = ("late", "Te laat in het eerste uur", self.day_minutes(p["class"], d) - late_by, teacher)
        if p["leerjaar"] >= 4 and self.rng.random() < 0.08:
            d = self.rng.choice(own)
            if d not in pupil_marks:
                pupil_marks[d] = ("absent-unexcused", "Niet afgemeld; geen geldige reden gegeven", 0, DESK)
        return pupil_marks

    def mark_refused_leave(self) -> None:
        """Extra leave refused before the May holiday: two pupils take it anyway."""
        self.refused = [next(p for p in self.pupils if p["class"] == cname and not p["moved_in"]) for cname in ("2H1", "4V1")]
        for p in self.refused:
            self.excuse(p, dt.date(2026, 4, 23), dt.date(2026, 4, 24), "Extra vakantieverlof voor een verre reis", "family-circumstance",
                        "rejected", dt.date(2026, 3, 30),
                        "Verlof buiten de schoolvakanties kan alleen als het beroep van een ouder dat nodig maakt; dat is niet aangetoond.")
            for d in (dt.date(2026, 4, 23), dt.date(2026, 4, 24)):
                self.marks[p["nc"]][d] = ("absent-unexcused", "Vakantieverlof niet toegekend, toch afwezig", 0, DESK)

    def mark_suikerfeest(self) -> None:
        """Suikerfeest (Friday 20 March 2026): leave granted for a religious obligation."""
        feast = dt.date(2026, 3, 20)
        self.celebrants = [p for p in self.pupils if p["class"] not in EXAM_CLASSES and p not in self.refused
                           and p["given"] in ("Amira", "Yusuf", "Mohammed", "Ayoub", "Rayan", "Salma", "Hira", "Adam")][:3]
        assert self.celebrants, "at least one pupil celebrates Suikerfeest"
        for p in self.celebrants:
            req = self.excuse(p, feast, feast, "Suikerfeest", "religious-observance", "approved", dt.date(2026, 3, 9), None)
            self.marks[p["nc"]][feast] = ("absent-excused", "Suikerfeest, verlof toegekend", 0, DESK)
            self.excuses[(p["nc"], feast)] = req

    def mark_leerplicht_case_a(self) -> None:
        """Leerplicht case A (3H1, reported): five unexcused school days in four weeks of January."""
        self.unexcused_a = next(p for p in self.pupils if p["class"] == "3H1" and not p["moved_in"] and self.age_on(p, dt.date(2026, 1, 12)) < 16)
        self.window_a = (dt.date(2026, 1, 12), dt.date(2026, 2, 6))
        days_a = [d for d in week_days(*self.window_a, self.days) if d.weekday() in (0, 1, 4)][:5]
        for d in days_a:
            self.marks[self.unexcused_a["nc"]][d] = ("absent-unexcused", "Niet afgemeld, ouders niet bereikbaar", 0, DESK)

    def mark_leerplicht_case_b(self) -> None:
        """Leerplicht case B (4H1, resolved after the report): four unexcused days before the toetsweek."""
        self.unexcused_b = next(p for p in self.pupils if p["class"] == "4H1" and not p["moved_in"] and p is not self.opstromer)
        self.window_b = (dt.date(2025, 10, 27), dt.date(2025, 11, 21))
        days_b = [d for d in week_days(*self.window_b, self.days) if d.weekday() in (0, 3)][:4]
        for d in days_b:
            self.marks[self.unexcused_b["nc"]][d] = ("absent-unexcused", "Gespijbeld; later toegegeven in een gesprek met de mentor", 0, DESK)

    def mark_often_ill(self) -> None:
        """Zorgwekend ziekteverzuim (2V1): a pupil who is often ill in periode 2."""
        self.often_ill = next(p for p in self.pupils if p["class"] == "2V1" and not p["moved_in"])
        p2 = [d for d in self.days if PERIODS[1][2] <= d <= PERIODS[1][3]]
        ill_days = [p2[i] for i in (3, 4, 11, 12, 13, 22, 30, 31, 40, 47, 48, 55)]
        for d in ill_days:
            self.marks[self.often_ill["nc"]][d] = ("absent-excused", "Ziek gemeld door ouder (buikpijn, hoofdpijn)", 0, DESK)

    def add_portal_excuses(self) -> None:
        """Guardians (or pupils of 18 and over) report some illness spells through the portal."""
        spell_owners = [p for p in self.pupils if any(m[0] == "absent-excused" and m[1].startswith("Ziek") for m in self.marks[p["nc"]].values())]
        for p in self.rng.sample(spell_owners, 20):
            spell = sorted(d for d, m in self.marks[p["nc"]].items() if m[0] == "absent-excused" and m[1].startswith("Ziek"))
            own = self.class_days(p["class"])
            run = [spell[0]]
            for d in spell[1:]:
                if own.index(d) == own.index(run[-1]) + 1:
                    run.append(d)
                else:
                    break
            req = self.excuse(p, run[0], run[-1], self.rng.choice(["Griep", "Koorts", "Buikgriep", "Migraine", "Verkouden en koorts"]),
                              "illness", "approved", run[0], None)
            for d in run:
                self.excuses[(p["nc"], d)] = req

    def add_attendance_records(self) -> None:
        """An attendance record per mark."""
        self.records_by_pupil: dict[str, list[dict]] = {}
        for p in self.pupils:
            rows = []
            for d in sorted(self.marks[p["nc"]]):
                status, reason, minutes, marker = self.marks[p["nc"]][d]
                rows.append(self.b.add("attendance-record", {
                    "sessionId": self.sessions[(p["class"], d)]["uuid"], "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"],
                    "cohortId": self.cohorts[p["class"]]["uuid"], "status": status, "minutesAttended": minutes, "markedBy": marker,
                    "markedAt": stamp(d, 8, 40 if status == "late" else 20) if status != "left-early" else stamp(d, 11, 0),
                    "reason": reason,
                    "excuseRequestId": (self.excuses[(p["nc"], d)]["uuid"] if (p["nc"], d) in self.excuses else None),
                    "_day": d,
                }))
            self.records_by_pupil[p["nc"]] = rows

    def add_attendance_flags(self) -> None:
        """The two attendance thresholds and the flags the leerplicht cases raised."""
        self.leerplicht = self.b.add("attendance-threshold", {
            "name": "Leerplicht: 16 uur ongeoorloofd verzuim in 4 weken", "kind": "leerplicht-16uur", "scope": "per-learner",
            "window": {"type": "rolling-weeks", "weeks": 4, "termId": None}, "metric": "unexcused-lesuren", "limit": 16,
            "lessonHourMinutes": 60,
            "onCross": {"notify": True, "notifyRoles": ["mentor", "coordinator"], "createFlag": True, "dataExchangeTarget": None},
            "active": True, "lifecycle": "active",
        })
        self.zorgwekend = self.b.add("attendance-threshold", {
            "name": "Zorgwekend ziekteverzuim: aanwezigheid onder 90 procent in een periode", "kind": "generic",
            "scope": "per-learner", "window": {"type": "fixed-term", "weeks": None, "termId": "2"},
            "metric": "attendance-percent-below", "limit": 90,
            "onCross": {"notify": True, "notifyRoles": ["mentor", "coordinator"], "createFlag": True, "dataExchangeTarget": None},
            "active": True, "lifecycle": "active",
        })

        self.unexcused_flag(self.unexcused_a, self.window_a, "reported", [
            {"recordedBy": MENTORS["3H1"], "recordedAt": stamp(dt.date(2026, 1, 21), 15, 30),
             "note": "Ouders gebeld over de afwezigheid; geen gehoor, voicemail ingesproken en een e-mail gestuurd.", "lifecycleAtRecording": "open"},
            {"recordedBy": ZORG, "recordedAt": stamp(dt.date(2026, 1, 28), 14, 0),
             "note": "Gesprek met de leerling: slaapt slecht en ziet op tegen school. Afspraak met ouders gepland.", "lifecycleAtRecording": "in-handling"},
            {"recordedBy": DESK, "recordedAt": stamp(dt.date(2026, 2, 9), 9, 0),
             "note": "Melding gedaan bij het DUO-verzuimloket; de leerplichtambtenaar nodigt leerling en ouders uit.", "lifecycleAtRecording": "in-handling"},
        ])
        self.unexcused_flag(self.unexcused_b, self.window_b, "resolved", [
            {"recordedBy": MENTORS["4H1"], "recordedAt": stamp(dt.date(2025, 11, 17), 15, 45),
             "note": "Gesprek met leerling en ouders; de leerling geeft toe te hebben gespijbeld. Afspraken over afmelden gemaakt.", "lifecycleAtRecording": "open"},
            {"recordedBy": DESK, "recordedAt": stamp(dt.date(2025, 11, 18), 9, 0),
             "note": "Melding gedaan bij het DUO-verzuimloket.", "lifecycleAtRecording": "in-handling"},
            {"recordedBy": MENTORS["4H1"], "recordedAt": stamp(dt.date(2026, 1, 16), 16, 0),
             "note": "Geen nieuw ongeoorloofd verzuim sinds de afspraken; dossier gesloten in overleg met de leerplichtambtenaar.", "lifecycleAtRecording": "reported"},
        ])

    def summary_of(self, p: dict, start: dt.date, end: dt.date) -> dict | None:
        own = [d for d in self.class_days(p["class"]) if start <= d <= end and d >= p["enrolled"]]
        if not own:
            return None
        pm = self.marks[p["nc"]]
        summary = {
            "absentExcusedCount": sum(1 for d in own if pm.get(d, ("",))[0] == "absent-excused"),
            "absentUnexcusedCount": sum(1 for d in own if pm.get(d, ("",))[0] == "absent-unexcused"),
            "lateCount": sum(1 for d in own if pm.get(d, ("",))[0] == "late"),
            "leftEarlyCount": sum(1 for d in own if pm.get(d, ("",))[0] == "left-early"),
        }
        absent = summary["absentExcusedCount"] + summary["absentUnexcusedCount"]
        summary["presentCount"] = len(own) - absent
        summary["attendancePercent"] = round(100 * (len(own) - absent) / len(own), 1)
        return summary

    def add_attendance_summaries(self) -> None:
        """The report card attendance per pupil per period."""
        ill_summary = self.summary_of(self.often_ill, PERIODS[1][2], PERIODS[1][3])
        assert ill_summary is not None and ill_summary["attendancePercent"] < 90
        ill_rows = [r for r in self.records_by_pupil[self.often_ill["nc"]] if r["status"].startswith("absent") and PERIODS[1][2] <= r["_day"] <= PERIODS[1][3]]
        self.b.add("attendance-flag", {
            "learnerId": self.often_ill["nc"], "attendanceThresholdId": self.zorgwekend["uuid"], "cohortId": self.cohorts["2V1"]["uuid"],
            "windowStart": PERIODS[1][2].isoformat(), "windowEnd": PERIODS[1][3].isoformat(),
            "metricValue": ill_summary["attendancePercent"], "breachingRecordIds": [r["uuid"] for r in ill_rows],
            "mentorId": MENTORS["2V1"], "flagKind": "langdurig-relatief-verzuim", "lifecycle": "in-handling",
            "interventions": [
                {"recordedBy": MENTORS["2V1"], "recordedAt": stamp(dt.date(2026, 2, 5), 15, 0),
                 "note": "Met ouders besproken dat het ziekteverzuim oploopt; ouders herkennen de klachten.", "lifecycleAtRecording": "open"},
                {"recordedBy": ZORG, "recordedAt": stamp(dt.date(2026, 3, 10), 13, 30),
                 "note": "Aangemeld bij de jeugdarts volgens de MAZL-aanpak; ouders hebben toestemming gegeven.", "lifecycleAtRecording": "in-handling"},
            ],
        })

    def is_absent(self, p: dict, day: dt.date) -> bool:
        return self.marks[p["nc"]].get(day, ("",))[0].startswith("absent")

    def graded_scope(self, cname: str) -> list[tuple[str, str, dict, dict]]:
        """(component, subject, plan, week) for every paper the class sits."""
        if cname in EXAM_CLASSES:
            return [(f"se{n}", s, self.pta[(cname, s)], SE_WEKEN[str(n)]) for n in (1, 2, 3)
                    for s in self.class_subjects[cname] if (cname, s) in self.pta]
        if self.class_by_name[cname][1] == 3:
            return [(f"tw{n}", s, self.plans[s], TOETSWEKEN[str(n)]) for n in (1, 2, 3) for s in KERNVAKKEN]
        return []

    def add_test_week_grades(self) -> None:
        """The toetsweek papers, the grades and the final grades."""
        self.papers: dict[tuple[str, str, str], dict] = {}
        for cname, *_rest in CLASSES:
            by_week: dict[str, list[tuple[str, str, dict, tuple]]] = {}
            for comp, s, plan, week in self.graded_scope(cname):
                by_week.setdefault(comp, []).append((comp, s, plan, week))
            for comp, items in by_week.items():
                self.add_test_papers(cname, comp, items)
        self.add_exam_accommodations()
        self.add_test_grades()
        self.add_final_grades()

    def add_test_papers(self, cname: str, comp: str, items: list[tuple[str, str, dict, tuple]]) -> None:
        """A class's papers for one toetsweek, in the aula in the week's time slots."""
        week = items[0][3]
        wdays = week_days(week[0], week[1], self.class_days(cname))
        slots = toetsweek_slots(items)
        assert len(slots) <= len(wdays) * len(SLOTS), f"{cname} {comp} fits its toetsweek"
        for index, slot in enumerate(slots):
            day = wdays[index // len(SLOTS)]
            (sh, sm), (eh, em) = SLOTS[index % len(SLOTS)]
            for s in slot:
                plan = next(pl for c_, s_, pl, _w in items if s_ == s)
                number = comp[2]
                subject = SUBJECTS[s][0]
                if cname in EXAM_CLASSES:
                    title = f"SE{number} {subject.lower()} {EXAM_CLASSES[cname]}"
                    minutes = 100 if cname == "5H1" else 120
                else:
                    title = f"Toetsweek {number}: {subject.lower()}, {CLASS_NAMES[cname]}"
                    minutes = 90
                self.papers[(cname, s, comp)] = self.b.add("exam", {
                    "title": title,
                    "description": f"Schriftelijke toets in de aula, {dutch_date(day)}.",
                    "courseId": self.courses[s]["uuid"], "sessionId": self.sessions[(cname, day)]["uuid"],
                    "cohortId": self.cohorts[cname]["uuid"], "curriculumPlanComponentId": comp, "gradeEntryComponentId": comp,
                    "scoringScheme": "points", "timeLimitMinutes": minutes, "maxAttempts": 1,
                    "availableFrom": stamp(day, sh, sm), "availableUntil": stamp(day, eh, em), "lifecycle": "closed",
                })
                self.papers[(cname, s, comp)]["_day"] = day
                self.papers[(cname, s, comp)]["_plan"] = plan

    def add_exam_accommodations(self) -> None:
        """Exam accommodations: pupils with a dyslexia statement, and one who sits papers apart."""
        dyslexic = sorted(self.rng.sample([p for p in self.pupils if not p["moved_in"]], 14), key=lambda p: p["nc"])
        for p in dyslexic:
            exam_class = p["class"] in EXAM_CLASSES
            self.b.add("exam-accommodation", {
                "learnerId": p["nc"], "submittedBy": ZORG, "accommodationKind": "extra-time-percentage", "value": 20,
                "evidenceRef": "Dyslexieverklaring in het leerlingdossier", "approvedBy": (EXAMSEC if exam_class else ZORG),
                "lifecycle": "active",
            })
        reader = dyslexic[0]
        self.b.add("exam-accommodation", {
            "learnerId": reader["nc"], "submittedBy": ZORG, "accommodationKind": "screen-reader-software",
            "evidenceRef": "Dyslexieverklaring in het leerlingdossier; voorleessoftware op een schoollaptop",
            "approvedBy": ZORG, "lifecycle": "active",
        })
        self.anxious = next(p for p in self.pupils if p["class"] == "6V1" and p not in dyslexic)
        self.b.add("exam-accommodation", {
            "learnerId": self.anxious["nc"], "submittedBy": ZORG, "accommodationKind": "separate-room",
            "evidenceRef": "Verklaring van de orthopedagoog over faalangst", "approvedBy": EXAMSEC, "lifecycle": "active",
        })

    def add_test_grades(self) -> None:
        """A grade per pupil per paper, sat in the toetsweek or at the inhaaltoets after it."""
        self.entries_by: dict[tuple[str, str], list[dict]] = {}
        for p in self.pupils:
            for comp, s, plan, week in self.graded_scope(p["class"]):
                if s not in p["subjects"]:
                    continue
                paper = self.papers[(p["class"], s, comp)]
                day = paper["_day"]
                if day < p["enrolled"]:
                    continue
                comment = None
                if self.is_absent(p, day):
                    # The inhaaltoets: the first school day after the week on which the pupil is in school.
                    after = [d for d in self.class_days(p["class"]) if d > week[1] and not self.is_absent(p, d)]
                    day = after[0]
                    comment = "Inhaaltoets na afwezigheid in de toetsweek."
                # Exam class pupils made it through the bovenbouw, so they sit a little higher.
                lift = 0.3 if p["class"] in EXAM_CLASSES else 0.0
                z = max(-2.5, min(2.5, p["ability"] + lift + SUBJECTS[s][2] + self.rng.gauss(0, 0.55)))
                value = round(max(1.0, min(10.0, 6.5 + 1.15 * z)), 1)
                if value < 5.0 and comment is None:
                    comment = "Onvoldoende; bespreek met je docent hoe je dit ophaalt."
                graded = day + dt.timedelta(days=6 if day.weekday() < 4 else 4)
                entry = self.b.add("grade-entry", {
                    "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"], "curriculumPlanId": plan["uuid"],
                    "componentId": comp, "courseId": self.courses[s]["uuid"], "cohortId": self.cohorts[p["class"]]["uuid"],
                    "sourceKind": "manual", "sessionId": self.sessions[(p["class"], day)]["uuid"], "value": value,
                    "gradeScaleId": self.scale["uuid"], "period": comp[2], "grader": self.teacher_for(p["class"], s),
                    "gradedAt": stamp(graded, 16, 0), "lifecycle": "published",
                })
                if comment is not None:
                    entry["comment"] = comment
                self.entries_by.setdefault((p["nc"], plan["uuid"]), []).append(entry)

    def add_final_grades(self) -> None:
        """A final grade per pupil per graded subject, from the weighted average of its grades."""
        self.final_grades: dict[tuple[str, str], dict] = {}
        for p in self.pupils:
            for comp_s in sorted({(s, plan["uuid"]) for _c, s, plan, _w in self.graded_scope(p["class"]) if s in p["subjects"]}):
                s, plan_uuid = comp_s
                entries = self.entries_by.get((p["nc"], plan_uuid), [])
                if not entries:
                    continue
                plan = next(pl for _c, s_, pl, _w in self.graded_scope(p["class"]) if pl["uuid"] == plan_uuid)
                weights = {c["componentId"]: c["weight"] for c in plan["components"]}
                value, breakdown = weighted_average(entries, weights)
                self.final_grades[(p["nc"], plan_uuid)] = self.b.add("final-grade", {
                    "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"], "courseId": self.courses[s]["uuid"],
                    "programmeId": self.programmes[p["stream"]]["uuid"], "curriculumPlanId": plan_uuid, "gradeScaleId": self.scale["uuid"],
                    "value": value, "passed": value >= 5.5, "breakdown": breakdown,
                    "lastRecomputedAt": max(e["gradedAt"] for e in entries),
                })

    def plan_for(self, p: dict, s: str) -> dict:
        if p["class"] in EXAM_CLASSES and (p["class"], s) in self.pta:
            return self.pta[(p["class"], s)]
        return self.plans[s]

    def add_report_cards(self) -> None:
        """The report cards."""
        names_by_uuid = {c["uuid"]: c["name"] for c in self.courses.values()}
        names_by_uuid.update({plan["uuid"]: plan["name"] for plan in self.all_plans if plan["uuid"] not in names_by_uuid})

        for (code, _label, start, end), period in zip(PERIODS, self.periods):
            for p in self.pupils:
                summary = self.summary_of(p, start, end)
                if summary is None:
                    continue
                grades = []
                for s in p["subjects"]:
                    plan = self.plan_for(p, s)
                    final = self.final_grades.get((p["nc"], plan["uuid"]))
                    if final is not None:
                        own = self.entries_by[(p["nc"], plan["uuid"])]
                        so_far = [e for e in own if int(e["period"]) <= int(code)]
                        weights = {c["componentId"]: c["weight"] for c in plan["components"]}
                        passed = weighted_average(so_far, weights)[0] >= 5.5 if so_far else None
                        grades.append({
                            "curriculumPlanId": plan["uuid"], "courseId": final["courseId"],
                            "periodAverage": final["breakdown"]["periods"].get(code), "passed": passed,
                            "sourceGradeEntryIds": [e["uuid"] for e in own if e["period"] == code],
                        })
                    else:
                        avg = round(max(3.5, min(9.6, 6.7 + 0.85 * p["ability"] + SUBJECTS[s][2] + self.rng.gauss(0, 0.4))), 1)
                        # No stored grades behind this line: the teacher's period average, as in the po set.
                        grades.append({"curriculumPlanId": plan["uuid"], "courseId": self.courses[s]["uuid"], "periodAverage": avg,
                                       "passed": avg >= 5.5})
                averaged = [g for g in grades if g["periodAverage"] is not None]
                weakest = min(averaged, key=lambda g: g["periodAverage"]) if averaged else None
                weakest_name = None
                if weakest is not None:
                    weakest_name = next(SUBJECTS[s][0] for s in p["subjects"] if self.plan_for(p, s)["uuid"] == weakest["curriculumPlanId"]).lower()
                    if weakest["periodAverage"] < 5.5:
                        weakest["teacherComment"] = f"Onvoldoende voor {weakest_name}; maak een afspraak voor extra uitleg in het steunuur."
                he = "hij" if p["boy"] else "zij"
                if p["class"] in EXAM_CLASSES:
                    options = [
                        f"{p['given']} werkt gericht naar het examen toe. Blijf {weakest_name} goed bijhouden.",
                        f"Een stabiele periode voor {p['given']}. Het examenrooster is bekend; plan de herhaling op tijd.",
                        f"{p['given']} is goed op weg. Voor {weakest_name} is het oefenen met oude examens aan te raden.",
                    ]
                elif p["leerjaar"] == 3:
                    options = [
                        f"{p['given']} heeft een duidelijk beeld van de profielkeuze. Let bij {weakest_name} op de huiswerkplanning.",
                        f"Een goede periode. {p['given']} bereidt de profielkeuze serieus voor, samen met de decaan.",
                        f"{p['given']} mag trotser zijn op de eigen inzet. Bij {weakest_name} helpt eerder beginnen met leren.",
                    ]
                elif p["leerjaar"] == 1:
                    options = [
                        f"{p['given']} is goed gewend in de brugklas en werkt steeds zelfstandiger.",
                        f"{p['given']} vindt de weg in de school. De agenda bijhouden gaat al beter; blijf dat oefenen.",
                        f"Een fijne start voor {p['given']}. Bij {weakest_name} mag {he} nog vaker vragen stellen in de les.",
                    ]
                else:
                    options = [
                        f"{p['given']} werkt goed mee in de les. Bij {weakest_name} is meer oefenen thuis nodig.",
                        f"{p['given']} heeft een goede werkhouding en helpt klasgenoten graag.",
                        f"Een wisselende periode voor {p['given']}. Het mentorgesprek gaat over plannen en {weakest_name}.",
                    ]
                self.b.add("report-card", {
                    "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"], "reportPeriodId": period["uuid"],
                    "cohortId": self.cohorts[p["class"]]["uuid"], "subjectGrades": grades,
                    # The readable copies the server writes on every save
                    # (ReportCardGradeLines), so the parent portal shows them.
                    "periodName": period["name"], "gradeLines": grade_lines(grades, names_by_uuid),
                    "attendanceSummary": summary,
                    "mentorComment": self.rng.choice(options), "composedAt": stamp(end + dt.timedelta(days=5), 16, 0),
                    "lifecycle": "published-to-parents",
                })

    def mentor_of(self, p: dict) -> str:
        return MENTORS[p["class"]]

    def add_care(self) -> None:
        """Care: support requests and dossier notes."""
        struggler = min((p for p in self.pupils if p["class"] == "1HV2"), key=lambda p: p["ability"])
        exam_anxious = self.anxious
        self.b.add("support-request", {
            "learnerId": self.often_ill["nc"], "raisedBy": ZORG, "supportDomain": "Zorgwekend ziekteverzuim",
            "description": "Veel ziekmeldingen in periode 2, vaak op maandag. Aangemeld bij de jeugdarts; afstemming met ouders en mentor.",
            "urgency": "medium", "lifecycle": "submitted",
        })
        self.b.add("support-request", {
            "learnerId": self.unexcused_a["nc"], "raisedBy": ZORG, "supportDomain": "Verzuim en welbevinden",
            "description": "Na het ongeoorloofde verzuim in januari: afstemming met de leerplichtambtenaar en het schoolmaatschappelijk werk.",
            "urgency": "high", "lifecycle": "submitted",
        })
        self.b.add("support-request", {
            "learnerId": struggler["nc"], "raisedBy": ZORG, "supportDomain": "Lezen en spelling (vermoeden van dyslexie)",
            "description": "Trage leessnelheid en veel spelfouten bij alle talen. Dyslexieonderzoek aangevraagd bij een extern bureau.",
            "urgency": "low", "lifecycle": "decided",
        })
        self.b.add("support-request", {
            "learnerId": exam_anxious["nc"], "raisedBy": ZORG, "supportDomain": "Faalangst bij toetsen",
            "description": "Blokkeert bij schriftelijke toetsen. Faalangstreductietraining in periode 1; toetsen in een aparte ruimte.",
            "urgency": "medium", "lifecycle": "decided",
        })

        notes = [
            (self.unexcused_a, self.mentor_of(self.unexcused_a), "2026-01-21", "phone-call-home", "Ouders gebeld over de afwezigheid op maandag en dinsdag; geen gehoor.", "care-team-only"),
            (self.unexcused_a, ZORG, "2026-01-28", "conversation", "Gesprek met de leerling over slapen, schermtijd en tegenzin in school. Vervolgafspraak over twee weken.", "care-team-only"),
            (self.unexcused_b, self.mentor_of(self.unexcused_b), "2025-11-17", "conversation", "Gesprek met leerling en ouders over het spijbelen. Afspraak: afmelden gaat voortaan via ouders.", "care-team-only"),
            (self.often_ill, self.mentor_of(self.often_ill), "2026-02-05", "concern", "Opnieuw ziek gemeld op maandag. Ouders vertellen over buikpijn voor schooldagen.", "care-team-only"),
            (self.often_ill, ZORG, "2026-03-10", "conversation", "Overleg met ouders; aanmelding bij de jeugdarts besproken en verstuurd.", "care-team-only"),
            (self.revise_mutual, DECAAN, "2026-02-26", "conversation", "Profielkeuze besproken: wiskunde A en B tegelijk kan niet. Advies: wiskunde A bij het EM-profiel.", "team-visible"),
            (self.revise_short, DECAAN, "2026-03-03", "conversation", "Keuzeformulier mist de tweede moderne vreemde taal. Frans of Duits kiezen en opnieuw indienen.", "team-visible"),
            (self.choosers[5], DECAAN, "2026-02-12", "conversation", "Twijfelt tussen NG en NT. Meeloopdag op een hogeschool afgesproken voor de meivakantie.", "team-visible"),
            (struggler, self.mentor_of(struggler), "2025-10-09", "observation", "Leest langzaam bij de talen en maakt veel spelfouten; besproken met de zorgcoördinator.", "care-team-only"),
            (exam_anxious, ZORG, "2025-09-18", "conversation", "Intake faalangstreductietraining; start in week 40, zes bijeenkomsten.", "care-team-only"),
            (exam_anxious, self.mentor_of(exam_anxious), "2025-11-28", "positive", "SE1 gemaakt in een aparte ruimte; de leerling was rustiger en tevreden over de voorbereiding.", "team-visible"),
            (self.advies_pupil, self.mentor_of(self.advies_pupil), "2025-10-02", "positive", "Werkt op vwo-niveau en helpt klasgenoten bij wiskunde. Het bijgestelde advies past.", "team-visible"),
            (self.opstromer, self.mentor_of(self.opstromer), "2025-09-12", "observation", "Opgestroomd van vmbo-tl naar havo 4. Went goed; extra aandacht voor wiskunde A afgesproken.", "team-visible"),
            (self.celebrants[0], DESK, "2026-03-09", "observation", "Verlofaanvraag voor Suikerfeest ontvangen en toegekend.", "team-visible"),
        ]
        for p, author, date, category, body, confidentiality in notes:
            self.b.add("dossier-note", {"learnerId": p["nc"], "authorId": author, "date": date, "category": category, "body": body,
                                        "confidentiality": confidentiality, "careTeamUserIds": [ZORG, self.mentor_of(p)]})

    # Two teachers on standby in the second hour of every weekday and one in two
    # afternoon hours, at the main location, for the school year. Each is a
    # teacher who works that day; the class day blocks mean some also teach then,
    # which the substitution dialog shows as "has a lesson then".
    def hhmm(self, t: tuple[int, int]) -> str:
        return f"{t[0]:02d}:{t[1]:02d}"

    def add_standby_hours(self) -> None:
        """Standby hours (timetabling-standby-slots)."""
        standby_plan = [(wd, 1) for wd in range(5) for _ in range(2)] + [(2, 4), (3, 5)]
        used: set[tuple[int, int, str]] = set()
        pool = [t for t in TEACHERS if t[0] not in MENTORS.values()] + [t for t in TEACHERS if t[0] in MENTORS.values()]
        for wd, hour in standby_plan:
            teacher = next(t for t in pool if WEEKDAYS[wd] in t[4] and (wd, hour, t[0]) not in used)
            used.add((wd, hour, teacher[0]))
            pool.append(pool.pop(pool.index(teacher)))
            self.b.add("standby-slot", {
                "teacherId": teacher[0], "weekday": WEEKDAYS[wd], "date": None,
                "startsAt": self.hhmm(BELL[hour][0]), "endsAt": self.hhmm(BELL[hour][1]),
                "vestigingId": self.locations["hoofd"]["uuid"],
                "validFrom": FIRST_DAY.isoformat(), "validUntil": LAST_DAY.isoformat(),
            })

    def add_lesson_notes(self) -> None:
        """Lesson notes (timetabling-lesson-note): Wiskunde B in havo 4."""
        wb_teacher = SUBJECT_TEACHER["WB"][1]
        tuesdays = [d for d in self.class_days("4H1") if d.weekday() == 1 and d >= dt.date(2026, 3, 3)][:5]
        lesson_notes = [
            (tuesdays[0], "Hoofdstuk 4: kansrekening", "Neem je rekenmachine mee.", "learners"),
            (tuesdays[1], "Hoofdstuk 4: oefentoets", "Maak thuis opgave 1 tot en met 11; we bespreken ze in de les.", "learners"),
            (tuesdays[2], "Hoofdstuk 4: oefentoets", "Maak thuis opgave 1 tot en met 11; we bespreken ze in de les.", "learners"),
            (tuesdays[3], "Hoofdstuk 4: oefentoets", "Maak thuis opgave 1 tot en met 11; we bespreken ze in de les.", "learners"),
            (tuesdays[4], None, "Laat ze opgave 12 tot en met 18 maken. Eén leerling mag om 10:00 weg voor de tandarts.", "cover"),
        ]
        for day, topic, text, audience in lesson_notes:
            self.b.add("lesson-note", {
                "sessionId": self.sessions[("4H1", day)]["uuid"], "cohortId": self.cohorts["4H1"]["uuid"],
                "topic": topic, "text": text, "audience": audience, "authorId": wb_teacher,
            })

    def add_visibility_rules(self) -> None:
        """Timetable visibility (timetabling-visibility-rules)."""
        # Pupils see their own class, the teachers of their own lessons and every
        # room; teachers see everything.
        self.b.add("timetable-visibility-policy", {
            "learnerSeesGroups": "own", "learnerSeesTeachers": "related", "learnerSeesRooms": "all",
            "instructorSeesGroups": "all", "instructorSeesTeachers": "all", "instructorSeesRooms": "all",
        })

    def add_story_layer(self) -> None:
        """The story layer, after every other object."""
        add_story(self.b, self.school, self.locations, self.rooms, self.courses, self.streams, self.programmes, self.cohorts, self.pupils)

        stamp_group_labels(self.b)

    def add_board_layer(self) -> None:
        """The board layer, after the story."""
        add_boards(self.b, self.courses)
        add_board_pupils(self.b, self.courses)
        add_lesson_and_store_boards(self.b, self.courses)
        add_guardian_and_item_bank_boards(self.b)
        add_leave_requests(self.b, LEAVE_REQUESTS)
        add_public_test_week(self.b, self.courses)
        add_next_steunles(self.b)
        add_extra_steunles(self.b)
        add_hand_in_states(self.b)
        add_teacher_day(self.b, self.courses)
        add_mentor_group_day(self.b)
        add_colleague_note(self.b)
        add_school_talks(self.b)
        add_teacher_notes_on_fenna(self.b)

    def assemble(self) -> dict:
        """The profile file's content, without the private working fields."""
        for rows in self.b.buckets.values():
            for row in rows:
                for key in [k for k in row if k.startswith("_")]:
                    del row[key]
        objects = {name: rows for name, rows in self.b.buckets.items() if rows}
        total = sum(len(rows) for rows in objects.values())
        return {
            "openapi": "3.0.0",
            "info": {
                "title": "Learniq example set: Secondary school",
                "version": "1.0.0",
                "description": "Zuiddrecht College, a fictional havo and vwo school in the fictional town of Zuiddrecht, through the 2025-2026 school year, with one pupil's autumn of 2026-2027 on top.",
            },
            "x-openregister": {
                "type": "profile",
                "app": "learniq",
                "profile": {
                    "id": SET,
                    "segment": SET,
                    "label": "Secondary school",
                    "description": "A fictional havo and vwo school with years 1 to 6, pupils, guardians and one full school year.",
                    "order": 2,
                    "objectCount": total,
                    "icon": "School",
                },
                "description": (
                    "An example set an operator picks in the first-time setup wizard (ADR-042, decision D21). NEVER imported on install. "
                    "Every object carries @self.configuration/register/schema and a fixed uuid in the ee02 namespace, so the import resolves "
                    "the live learniq register without this descriptor declaring components.registers (which would re-point the register at "
                    "this profile config id and overwrite its authorization block), a second load adds nothing, and occ "
                    "learniq:example-set:remove vo removes exactly these objects. Generated by scripts/example-sets/vo.py; the contract is "
                    "openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md. Every person, address, school and code in it is fictional."
                ),
                "seedData": {
                    "description": (
                        "One havo/vwo school with two locations, eleven classes from the brugklas to havo 5 and vwo 6, about 300 pupils and "
                        "their guardians, a mentor and subject teachers per class, a school day per class per day of 2025-2026 with the "
                        "absences recorded and three verzuim flags, three report periods with report cards, the leerjaar 3 profielkeuze, SE "
                        "grades and SE final grades for the exam classes, one incoming schooladvies with the intake rounds, exam "
                        "accommodations, support requests and dossier notes."
                    ),
                    "objects": objects,
                },
            },
            "paths": {},
            "components": {},
            # The PDFs the load attaches to these rows (ExampleSetFiles); the import never reads this key.
            "x-example-files": example_files(objects),
        }


# The pupil whose papers carry their PDF (school-documents-on-the-portal T6): Fenna de Jong, the student portal's story.
FILED_LEARNER = "vo-leerling-121"


def example_files(buckets: dict[str, list[dict]]) -> list[dict]:
    """The files the load attaches (school-documents-on-the-portal T6): a PDF of each of Fenna's published report
    cards and of her approved profile choice, so her Documenten page lists them. Draws no random number."""
    profile = next(p for p in buckets["learner-profile"] if p.get("ncUserId") == FILED_LEARNER)
    child = f"{profile['givenName']} {profile['familyName']}"
    school = buckets["school"][0]["name"]
    files = [report_card_file(card, child, school) for card in buckets["report-card"]
             if card["learnerRef"] == profile["uuid"] and card.get("lifecycle") == "published-to-parents"]
    courses = {c["uuid"]: c["name"] for c in buckets["course"]}
    programmes = {p["uuid"]: p["name"] for p in buckets.get("programme", [])}
    for choice in buckets.get("subject-choice", []):
        if choice.get("learnerRef") != profile["uuid"] or choice.get("lifecycle") not in ("approved", "locked"):
            continue
        name = f"Profielkeuze {choice['academicYear']}"
        files.append(file_of(choice, name + ".pdf", f"{name}: {child}", [
            school, "", f"Opleiding: {programmes.get(choice['programmeId'], '')}",
            "Gekozen vakken: " + ", ".join(courses[c] for c in choice.get("selectedElectiveCourseIds", []) if c in courses),
            "Akkoord van een ouder: " + ("ja" if choice.get("guardianConsentGiven") else "nee"),
        ]))
    return files


# --- the story layer: Fenna de Jong's autumn of 2026-2027 (example-sets-are-the-four-schools) -----------
STORY_YEAR = "2026-2027"
STORY_FIRST_DAY = dt.date(2026, 8, 17)
TODAY = dt.date(2026, 10, 5)
# The 3HV-B teacher per subject: an existing teacher of that subject, so no new account is needed.
STORY_TEACHERS = {
    "NE": "vo-docent-01", "EN": "vo-docent-03", "WA": "vo-docent-07", "EC": "vo-docent-13", "GS": "vo-docent-10",
    "BE": "vo-docent-14", "AK": "vo-docent-12", "MA": "vo-docent-11", "CKV": "vo-docent-19", "LO": "vo-docent-21",
}
STORY_MENTOR = "vo-docent-01"
# Rooms of the main building, numbered floor, then number.
STORY_ROOMS = ["1.12", "2.14", "0.21", "1.08", "1.05", "2.03", "2.10", "2.04", "0.10"]
# 3HV-B's Monday: lesson hour, subject (None for the mentor hour), room code.
H4B_MONDAY = [(1, "NE", "1.12"), (2, "WA", "2.14"), (3, "EC", "1.08"), (4, "EN", "1.05"), (5, "GS", "2.03"),
              (6, None, "1.12"), (7, "LO", "H-GYM")]
# The rest of 3HV-B's week of 5 October, in the shape of the Monday: lesson hour, subject, room code. Tuesday's
# first hour (economie) and eighth hour (steunles wiskunde) are written with the story's Tuesday.
H4B_WEEK = {
    1: [(2, "NE", "1.12"), (3, "MA", "1.05"), (4, "WA", "2.14"), (5, "BE", "1.08"), (6, "EN", "1.05")],
    # Wednesday as LqLearnerToday draws it; its 6th and 7th hour come with add_lesson_and_store_boards().
    2: [(1, "NE", "1.12"), (2, "WA", "2.03"), (3, "BI", "2.10"), (4, "EN", "2.04"), (5, "GS", "1.08")],
    3: [(1, "WA", "2.14"), (2, "EC", "1.08"), (3, "BE", "1.08"), (4, "GS", "2.03"), (5, "LO", "H-GYM"), (6, "NE", "1.12")],
    4: [(1, "EN", "1.05"), (2, "AK", "1.05"), (3, "WA", "2.14"), (4, "MA", "1.05"), (5, "EC", "1.08")],
}
# Period 1 of 2026-2027 per subject: (componentId, label, weight, kind, date, grade or None for one still to come).
# The grades give the averages on the boards: Nederlands 7,0, Engels 7,1, wiskunde A 5,2, economie 6,4,
# geschiedenis 7,8, bedrijfseconomie 6,3, aardrijkskunde 6,9, maatschappijleer 7,2; 6,7 over these eight.
STORY_COMPONENTS = {
    "NE": [("toets-fictie", "Toets fictie en leesvaardigheid", 1, "assessment", dt.date(2026, 9, 3), 7.1),
           ("betoog", "Schrijfopdracht betoog", 1, "assignment", dt.date(2026, 9, 22), 6.8)],
    "EN": [("so-grammatica-u1", "SO grammatica unit 1", 1, "assessment", dt.date(2026, 9, 16), 7.4),
           ("leestoets", "Leestoets", 2, "assessment", dt.date(2026, 10, 2), 6.9),
           ("so-woordjes-u2", "SO woordjes unit 2", 1, "assessment", dt.date(2026, 10, 5), None)],
    "WA": [("so-h1", "SO hoofdstuk 1", 1, "assessment", dt.date(2026, 9, 10), 6.1),
           ("toets-h12", "Toets hoofdstuk 1 en 2", 3, "assessment", dt.date(2026, 9, 24), 4.7),
           ("so-h3", "SO hoofdstuk 3", 1, "assessment", dt.date(2026, 10, 1), 5.8),
           ("toets-h34", "Toets hoofdstuk 3 en 4", 3, "assessment", dt.date(2026, 11, 10), None)],
    "EC": [("po-huishoudboekje", "Praktische opdracht huishoudboekje", 2, "assignment", dt.date(2026, 9, 11), 6.3),
           ("so-h1", "SO hoofdstuk 1", 1, "assessment", dt.date(2026, 9, 30), 6.6)],
    "GS": [("toets-t12", "Toets tijdvak 1 en 2", 3, "assessment", dt.date(2026, 9, 17), 7.8),
           ("toets-t34", "Toets tijdvak 3 en 4", 3, "assessment", dt.date(2026, 10, 8), None)],
    "BE": [("so-h1", "SO hoofdstuk 1", 1, "assessment", dt.date(2026, 9, 8), 6.0),
           ("so-h2", "SO hoofdstuk 2", 1, "assessment", dt.date(2026, 9, 29), 6.5)],
    "AK": [("so-h1", "SO hoofdstuk 1", 1, "assessment", dt.date(2026, 9, 18), 6.9)],
    "MA": [("po-nieuwsanalyse", "Praktische opdracht nieuwsanalyse", 1, "assignment", dt.date(2026, 9, 23), 7.2)],
}
# CKV and LO are judged in words, on the O/V/G scale: (componentId, label, date, value 1 O, 2 V, 3 G).
STORY_JUDGED = {
    "CKV": ("kunstdossier-1", "Kunstdossier deel 1", dt.date(2026, 9, 21), 2),
    "LO": ("atletiek", "Atletiek", dt.date(2026, 9, 25), 3),
}
# Homework and tests of week 41 and the toetsweek: (subject, title, due, lesson hour on that day or None,
# componentId when it is a test, instructions).
STORY_HOMEWORK = [
    ("NE", "Leesverslag inleveren", stamp(TODAY, 8, 30), 1, None,
     "Lever je leesverslag in bij meneer Jansen. Neem ook je leesboek mee."),
    ("WA", "Paragraaf 3.2, opgave 14 tot en met 22", stamp(TODAY, 9, 20), 2, None, "Maak de opgaven en neem ze mee naar de les."),
    ("EN", "SO woordjes unit 2", stamp(TODAY, 11, 20), 4, "so-woordjes-u2", "Leer de woorden van unit 2. Het SO telt 1 keer mee."),
    # Due last Friday, as board vaartveld/MyOverview draws it ("Vrijdag 2 okt", handed in late).
    ("EC", "Hoofdstuk 2, opgave 8 tot en met 15", stamp(dt.date(2026, 10, 2), 8, 30), None, None, "Maak de opgaven en neem ze mee naar de les."),
    ("GS", "Toets tijdvak 3 en 4", stamp(dt.date(2026, 10, 8), 8, 30), None, "toets-t34", "Leer tijdvak 3 en 4. De toets telt 3 keer mee."),
    ("WA", "Paragraaf 3.3, opgave 23 tot en met 31", stamp(dt.date(2026, 10, 8), 8, 30), None, None, "Maak de opgaven en neem ze mee naar de les."),
    ("WA", "Toets hoofdstuk 3 en 4", stamp(dt.date(2026, 11, 10), 8, 30), None, "toets-h34", "In de toetsweek. De toets telt 3 keer mee."),
]


def story_weighted(entries: list[tuple[str, float, float]]) -> tuple[float, dict]:
    """weighted_average() for the story's (componentId, value, weight) rows, all in period 1."""
    total = sum(v * w for _c, v, w in entries)
    weight_sum = sum(w for _c, _v, w in entries)
    breakdown = {
        "periods": {"1": round(total / weight_sum, 4)},
        "components": {c: {"value": v, "weight": float(w), "contribution": v * w} for c, v, w in entries},
    }
    return round(total / weight_sum, 4), breakdown


def story_one_decimal(value: float) -> float:
    """A number to one decimal, halves up, as SubjectStanding writes it."""
    return round(value + 1e-9, 1)


STANDING_FIELDS = ["weightedSum", "weightTotal", "passMark", "nextTestName", "nextTestWeight", "nextTestDueAt", "markNeeded",
                   "ifLowerMark", "ifLowerAverage", "ifMark", "ifAverage", "ifHigherMark", "ifHigherAverage"]


def subject_standing(plan: dict, breakdown: dict, due: str | None) -> dict:
    """The standing fields lib/Grading/SubjectStanding.php writes on a final grade: her marks
    added up, the plan's next component without a mark, the mark that brings her back to the
    pass mark and the average three whole marks give (vaartveld/Detail)."""
    out = dict.fromkeys(STANDING_FIELDS)
    graded = breakdown["components"]
    total = sum(c["value"] * c["weight"] for c in graded.values() if "value" in c)
    weight_sum = sum(c["weight"] for c in graded.values() if "value" in c)
    if plan.get("formula", "weighted-average") != "weighted-average" or weight_sum <= 0:
        return out
    pass_mark = next((float(r["minValue"]) for r in plan.get("passRules", []) if r.get("componentId") is None), None)
    out.update({"weightedSum": story_one_decimal(total), "weightTotal": float(weight_sum), "passMark": pass_mark})
    nxt = next((c for c in plan["components"] if c["componentId"] not in graded), None)
    if nxt is None:
        return out
    weight = float(nxt["weight"])
    needed = None
    if pass_mark is not None and total / weight_sum < pass_mark:
        mark = math.ceil(((pass_mark * (weight_sum + weight) - total) / weight) * 10 - 1e-9) / 10
        needed = max(mark, 1.0) if mark <= 10 else None
    centre = needed if needed is not None else story_one_decimal(total / weight_sum)
    middle = min(max(float(math.floor(centre + 0.5)), 2.0), 9.0)
    marks = [middle - 1.0, middle, middle + 1.0]
    effects = [story_one_decimal((total + m * weight) / (weight_sum + weight)) for m in marks]
    out.update({
        "nextTestName": nxt["label"], "nextTestWeight": weight, "nextTestDueAt": due, "markNeeded": needed,
        "ifLowerMark": marks[0], "ifLowerAverage": effects[0], "ifMark": marks[1], "ifAverage": effects[1],
        "ifHigherMark": marks[2], "ifHigherAverage": effects[2],
    })
    return out


def dutch_mark(value: float) -> str:
    """A mark as a Dutch pupil reads it, as GradeNotice::mark() writes it: one decimal, a comma."""
    return f"{value:.1f}".replace(".", ",")


def stamp_subject_standing(b: Builder) -> None:
    """After every layer: fill the standing fields of each current final grade from its plan as it
    stands, the next test's date from the earliest assignment of her group that tests it, as
    lib/Service/SubjectStandingReader.php reads them."""
    plans = {p["uuid"]: p for p in b.buckets["curriculum-plan"]}
    cohorts = {}
    for entry in b.buckets["grade-entry"]:
        cohorts.setdefault((entry["learnerId"], entry["curriculumPlanId"]), entry.get("cohortId"))
    for final in b.buckets["final-grade"]:
        if final.get("current") is not True:
            continue
        plan = plans[final["curriculumPlanId"]]
        nxt = next((c["componentId"] for c in plan["components"] if c["componentId"] not in final["breakdown"]["components"]), None)
        group = cohorts.get((final["learnerId"], final["curriculumPlanId"]))
        dues = sorted(
            (a["dueAt"] for a in b.buckets["assignment"]
             if nxt is not None and a.get("curriculumPlanComponentId") == nxt and a.get("courseId") == final["courseId"]
             and a.get("dueAt") and (group is None or not a.get("cohortId") or a["cohortId"] == group)),
            key=lambda d: dt.datetime.fromisoformat(d),
        )
        final.update(subject_standing(plan, final["breakdown"], dues[0] if dues else None))


def add_story(b: Builder, school: dict, locations: dict, rooms: dict, courses: dict, streams: dict, programmes: dict,
              cohorts: dict, pupils: list[dict]) -> dict:
    """Fenna de Jong in havo/vwo leerjaar 3, class 3HV-B, on Monday 5 October 2026 (example-sets-are-the-four-schools).

    Added after every other object and drawing no random number, so no
    existing uuid or value moves. The only edits to earlier objects are values:
    one havo 3 pupil and her parents get the story's names (Fenna, Marieke
    and Erik de Jong, as the learniq boards draw them), her profielkeuze gets
    geschiedenis as the fifth subject, her report cards use her new first
    name, and the havo 3 enrolments are completed because the class goes on
    as 3HV-B.

    @spec openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md
    """
    return FennaStory(b, school, locations, rooms, courses, streams, programmes, cohorts, pupils).add()


class FennaStory:
    """The objects of Fenna de Jong's autumn of 2026, added in a fixed order after every other object."""

    def __init__(self, b: Builder, school: dict, locations: dict, rooms: dict, courses: dict, streams: dict, programmes: dict,
                 cohorts: dict, pupils: list[dict]) -> None:
        self.b = b
        self.school = school
        self.locations = locations
        self.rooms = rooms
        self.courses = courses
        self.streams = streams
        self.programmes = programmes
        self.havo3 = sorted((p for p in pupils if p["class"] == "3H1"), key=lambda p: p["nc"])
        self.noor = next(p for p in self.havo3 if p["given"] == "Vera" and p["surname"] == "Kamillemeer")
        self.profile = self.noor["profile_obj"]
        self.mother, self.father = self.noor["guardians"]
        assert len(self.noor["guardians"]) == 2 and self.noor["family"] not in {q["family"] for q in pupils if q is not self.noor}

    def add(self) -> dict:
        self.give_story_names()
        self.add_rooms_scale_and_class()
        self.add_toetsplannen()
        self.add_lessons()
        self.add_grades()
        self.add_absence()
        self.add_steunles()
        self.add_mentor_talks()
        self.add_school_calendar()
        self.add_homework_and_tests()
        self.add_rest_of_week()
        return {"noor": self.noor["nc"], "father": self.father["ncUserId"]}

    def give_story_names(self) -> None:
        """One havo 3 pupil and her parents get the story's names, and her profielkeuze of last spring its five subjects."""
        old_given = self.noor["given"]
        self.noor["given"], self.noor["surname"] = "Fenna", "de Jong"
        self.profile.update({"givenName": "Fenna", "familyName": "de Jong"})
        self.mother.update({"givenName": "Marieke", "familyName": "de Jong"})
        self.father.update({"givenName": "Erik", "familyName": "de Jong"})
        for card in self.b.buckets["report-card"]:
            if card["learnerId"] == self.noor["nc"]:
                card["mentorComment"] = card["mentorComment"].replace(old_given, "Fenna")
        # Her profielkeuze of last spring: economie en maatschappij with bedrijfseconomie and aardrijkskunde,
        # and geschiedenis, the five subjects on her grade list. Signed by her father.
        self.noor["choice"].update({
            "selectedElectiveCourseIds": [self.courses[c]["uuid"] for c in ["EC", "WA", "GS", "BE", "AK"]],
            "guardianConsentBy": self.father["ncUserId"], "guardianConsentByRef": self.father["uuid"],
            "validationErrors": [], "lifecycle": "approved",
        })

    def add_rooms_scale_and_class(self) -> None:
        """The rooms, the band scale and the class 3HV-B."""
        hoofd = self.locations["hoofd"]
        self.story_rooms = dict(self.rooms)
        for code in STORY_ROOMS:
            self.story_rooms[code] = self.b.add("room", {
                "name": f"Lokaal {code}", "code": code, "capacity": 30, "kind": "classroom",
                "facilities": ["digibord"], "buildingCode": hoofd["vestigingscode"], "floor": code[0],
            })
        self.words = self.b.add("grade-scale", {
            "name": "Beoordeling onvoldoende, voldoende, goed", "kind": "band", "min": 1, "max": 3, "passThreshold": 2,
            "roundingRule": "half-up-int", "lifecycle": "active",
            "bands": [
                {"bandId": "O", "label": "Onvoldoende", "minValue": 1, "maxValue": 1, "pass": False},
                {"bandId": "V", "label": "Voldoende", "minValue": 2, "maxValue": 2, "pass": True},
                {"bandId": "G", "label": "Goed", "minValue": 3, "maxValue": 3, "pass": True},
            ],
        })
        self.numeric = self.b.buckets["grade-scale"][0]
        self.subjects = list(STORY_TEACHERS)
        teacher_ids = [STORY_MENTOR] + [t for s, t in STORY_TEACHERS.items() if t != STORY_MENTOR]
        self.h4b = self.b.add("cohort", {
            "name": "3HV-B", "programmeId": self.programmes["havo"]["uuid"], "courseId": self.streams["havo"]["uuid"],
            "teacherIds": list(dict.fromkeys(teacher_ids)), "learnerIds": [p["nc"] for p in self.havo3],
            "period": "Schooljaar", "academicYear": STORY_YEAR, "lifecycle": "active", "locationId": hoofd["uuid"],
            "teacherAssignments": [{"teacherId": STORY_MENTOR, "role": "primary", "days": list(WEEKDAYS)}],
            # The class's mentor, who switches My timetable to its week (week-timetable-grid T3).
            "mentorId": STORY_MENTOR,
            "notes": "Havo/vwo leerjaar 3, de klas van meneer Jansen.", "kind": "teaching", "programmeYear": 3,
        })
        self.learner_refs = [p["profile_obj"]["uuid"] for p in self.havo3]
        self.parent_ids = sorted({g["ncUserId"] for p in self.havo3 for g in p["guardians"]})
        for p in self.havo3:
            # Last year's enrolment is done; the school year rollover puts the class in 3HV-B.
            p["enrolment"]["lifecycle"] = "completed"
            self.b.add("enrolment", {
                "learnerId": p["nc"], "learnerRef": p["profile_obj"]["uuid"], "courseId": self.streams["havo"]["uuid"],
                "source": "system", "cohortId": self.h4b["uuid"], "cohortName": "3HV-B", "lifecycle": "active",
                "inschrijvingDate": p["enrolment"]["inschrijvingDate"], "volgnummer": p["volgnummer"],
                "locationId": hoofd["uuid"], "leerjaar": 3,
            })
        for s in self.subjects:
            self.b.add("subjectteacherassignment", {"cohortId": self.h4b["uuid"], "courseId": self.courses[s]["uuid"], "teacherId": STORY_TEACHERS[s]})

    def add_toetsplannen(self) -> None:
        """The toetsplannen and period 1 of 2026-2027."""
        self.plans = {}
        for s in self.subjects:
            name = SUBJECTS[s][0]
            if s in STORY_JUDGED:
                comp_id, label, _date, _value = STORY_JUDGED[s]
                components = [{"componentId": comp_id, "label": label, "weight": 1, "period": "1", "kind": "assignment"}]
                scale_id = self.words["uuid"]
            else:
                components = [{"componentId": c, "label": label, "weight": w, "period": "1", "kind": kind}
                              for c, label, w, kind, _d, _v in STORY_COMPONENTS[s]]
                scale_id = self.numeric["uuid"]
            self.plans[s] = self.b.add("curriculum-plan", {
                "name": f"Toetsplan {name.lower()} 3HV-B, {STORY_YEAR}", "kind": "generic", "formula": "weighted-average",
                "requiredCourseIds": [self.courses[s]["uuid"]], "electiveCourseIds": [], "gradeScaleId": scale_id,
                "components": components, "passRules": [{"componentId": None, "minValue": 5.5 if s not in STORY_JUDGED else 2}],
                "periods": [{"periodId": "1", "label": "Periode 1", "startDate": STORY_FIRST_DAY.isoformat(), "endDate": "2026-11-27"}],
                "lifecycle": "published",
            })
        self.b.add("report-period", {
            "name": "Periode 1", "academicYear": STORY_YEAR, "periodCode": "1", "startDate": STORY_FIRST_DAY.isoformat(),
            "endDate": "2026-11-27", "curriculumPlanIds": [self.plans[s]["uuid"] for s in self.subjects], "cohortIds": [self.h4b["uuid"]],
            "lockDate": stamp(dt.date(2026, 12, 4), 17, 0), "attendanceIncluded": True, "lifecycle": "open",
            "holidays": [{"name": "Vakantie", "startDate": "2026-10-17", "endDate": "2026-10-25"}],
            "studyDays": [], "schoolId": self.school["uuid"],
        })

    def lesson(self, day: dt.date, hour: int, s: str | None, code: str, lifecycle: str) -> dict:
        (sh, sm), (eh, em) = BELL[hour - 1]
        room = self.story_rooms[code]
        return self.b.add("session", {
            "cohortId": self.h4b["uuid"], "courseId": self.courses[s]["uuid"] if s else None,
            "title": SUBJECTS[s][0] if s else "Mentoruur",
            "startsAt": stamp(day, sh, sm), "endsAt": stamp(day, eh, em),
            "location": room["name"], "roomId": room["uuid"], "lifecycle": lifecycle, "lessonHour": hour,
        })

    def add_lessons(self) -> None:
        """The lessons: the Mondays her absence and late arrivals fall on, Monday 5 and Tuesday 6 October."""
        self.mondays = {}
        for day in (dt.date(2026, 9, 7), dt.date(2026, 9, 14), dt.date(2026, 9, 28), TODAY):
            self.mondays[day] = {hour: self.lesson(day, hour, s, code, "completed" if day < TODAY else "scheduled")
                                 for hour, s, code in H4B_MONDAY}
        today = self.mondays[TODAY]
        moved = self.story_rooms["0.21"]
        today[3].update({
            "roomId": moved["uuid"], "location": moved["name"], "changeReasonKind": "room-unavailable",
            "changeReason": "Lokaal 1.08 is vandaag niet beschikbaar; economie is in lokaal 0.21.",
            "affectedLearnerIds": list(self.h4b["learnerIds"]), "affectedParentIds": self.parent_ids,
        })
        today[7].update({
            "lifecycle": "cancelled", "changeReasonKind": "teacher-absence", "changeReason": "De docent is afwezig.",
            "affectedLearnerIds": list(self.h4b["learnerIds"]), "affectedParentIds": self.parent_ids,
        })
        # The day's message to 3HV-B on its first changed lesson (vaartveld/Berichten), as TimetableDayNoticeHandler
        # writes it; a load fires no transition.
        today[3].update({
            "noticeSubject": "Roosterwijziging voor maandag 5 oktober",
            "noticeText": "Economie zit het 3e uur in lokaal 0.21. Het 7e uur lichamelijke opvoeding vervalt.",
            "senderLine": "Roosterkamer", "noticeAt": "2026-10-05T07:30:00+02:00", "pupilNotice": True,
        })
        tuesday = dt.date(2026, 10, 6)
        tuesday_first = self.lesson(tuesday, 1, "EC", "1.08", "scheduled")
        self.steunles = self.lesson(tuesday, 8, "WA", "2.14", "scheduled")
        self.steunles["title"] = "Steunles wiskunde"
        self.lesson_on = {(TODAY, hour): s for hour, s in today.items()}
        self.lesson_on[(tuesday, 1)] = tuesday_first

    def add_grades(self) -> None:
        """Her grades and final grades."""
        finals = {}
        for s in self.subjects:
            course = self.courses[s]
            if s in STORY_JUDGED:
                comp_id, label, day, value = STORY_JUDGED[s]
                rows = [(comp_id, label, day, value, 1, self.words)]
            else:
                rows = [(c, l_, d, v, w, self.numeric) for c, l_, w, _k, d, v in STORY_COMPONENTS[s] if v is not None]
            stored = []
            for comp_id, label, day, value, weight, scale in rows:
                # The English reading test is the newest grade, entered on Friday 2 October at 15.42.
                when = stamp(day, 15, 42) if (s, comp_id) == ("EN", "leestoets") else stamp(day, 16, 0)
                stored.append(self.b.add("grade-entry", {
                    "learnerId": self.noor["nc"], "learnerRef": self.profile["uuid"], "curriculumPlanId": self.plans[s]["uuid"],
                    "componentId": comp_id, "courseId": course["uuid"], "courseName": course["name"], "componentLabel": label, "cohortId": self.h4b["uuid"],
                    "sourceKind": "manual", "value": value, "gradeScaleId": scale["uuid"], "weight": weight, "period": "1",
                    "grader": STORY_TEACHERS[s], "gradedAt": when, "visibleFrom": when, "lifecycle": "published",
                }))
            if s in STORY_JUDGED:
                continue
            value, breakdown = story_weighted([(e["componentId"], e["value"], e["weight"]) for e in stored])
            if s == "EN":
                # Her message about the newest grade, as the roll-up writes it at publish
                # (lib/Service/GradeNotice.php, vaartveld/Berichten). Older grades carry none:
                # the set starts after she read them.
                newest = next(e for e in stored if e["componentId"] == "leestoets")
                newest.update({
                    "noticeSubject": f"Je cijfer voor de leestoets {course['name']} staat erin",
                    "noticeText": f"Je hebt een {dutch_mark(newest['value'])}. Je gemiddelde voor {course['name']} is nu {dutch_mark(value)}.",
                    "pupilNotice": True,
                })
            finals[s] = self.b.add("final-grade", {
                "learnerId": self.noor["nc"], "learnerRef": self.profile["uuid"], "courseId": course["uuid"],
                "programmeId": self.programmes["havo"]["uuid"], "curriculumPlanId": self.plans[s]["uuid"], "gradeScaleId": self.numeric["uuid"],
                "value": value, "passed": value >= 5.5, "breakdown": breakdown,
                # What her next test does, as the roll-up writes it (vaartveld/Detail).
                "courseName": course["name"], "current": True, **dict.fromkeys(STANDING_FIELDS),
                # Who teaches her the subject, for "Stuur meneer Demir een bericht" (vaartveld/Detail).
                "teacherName": TEACHER_BY_ID[STORY_TEACHERS[s]][1], "teacherRef": STORY_TEACHERS[s],
                "lastRecomputedAt": max(e["gradedAt"] for e in stored),
            })

    def add_absence(self) -> None:
        """Her absence: one day ill (reported by her father), late twice in the first hour."""
        ill = dt.date(2026, 9, 14)
        excuse = self.b.add("excuse-request", {
            "learnerId": self.noor["nc"], "learnerRef": self.profile["uuid"], "submittedBy": self.father["ncUserId"], "submittedByRef": self.father["uuid"],
            "dateFrom": ill.isoformat(), "dateTo": ill.isoformat(), "reason": "Fenna is ziek", "reasonKind": "illness",
            "submittedAuthLevel": "basic", "decidedBy": DESK, "decidedAt": stamp(ill, 8, 15), "decisionNote": None,
            "lifecycle": "approved",
        })
        for hour in sorted(self.mondays[ill]):
            self.b.add("attendance-record", {
                "sessionId": self.mondays[ill][hour]["uuid"], "learnerId": self.noor["nc"], "learnerRef": self.profile["uuid"],
                "cohortId": self.h4b["uuid"], "status": "absent-excused", "minutesAttended": 0, "markedBy": DESK,
                "markedAt": stamp(ill, 8, 20), "reason": "Ziek gemeld door vader", "excuseRequestId": excuse["uuid"],
                "absenceReasonKind": "illness",
            })
        late_minutes = {dt.date(2026, 9, 7): 10, dt.date(2026, 9, 28): 5}
        for day, minutes in late_minutes.items():
            self.b.add("attendance-record", {
                "sessionId": self.mondays[day][1]["uuid"], "learnerId": self.noor["nc"], "learnerRef": self.profile["uuid"],
                "cohortId": self.h4b["uuid"], "status": "late", "minutesAttended": LESSON - minutes, "markedBy": STORY_MENTOR,
                "markedAt": stamp(day, 8, 40), "reason": "Te laat in het eerste uur", "lateMinutes": minutes,
            })
        self.b.add("attendance-summary", {
            "learnerId": self.noor["nc"], "learnerRef": self.profile["uuid"], "schoolYear": STORY_YEAR,
            "absentDays": 1, "absentAuthorisedDays": 1, "absentUnauthorisedDays": 0,
            "lateCount": len(late_minutes), "lateMinutes": sum(late_minutes.values()),
            "updatedAt": stamp(TODAY, 7, 0), "teacherIds": list(self.h4b["teacherIds"]),
        })

    def add_steunles(self) -> None:
        """Steunles wiskunde: Tuesday's 8th hour, 12 places, 6 taken."""
        offer = self.b.add("elective-offer", {
            "name": "Steunles wiskunde",
            "description": "Elke dinsdag het 8e uur, van 15.20 tot 16.10 uur in lokaal 2.14. Meneer Bos legt uit wat je lastig vindt. Je schrijft je per keer in.",
            # The subject it supports: Fenna's page of wiskunde A lists it with its sign-up (vaartveld/Detail).
            "courseId": self.steunles["courseId"],
            "sessionIds": [self.steunles["uuid"]], "timetableSessionRefs": [], "capacityPerLesson": 12,
            "eligibleCohortIds": [self.h4b["uuid"]], "windowMode": "relative", "opensDaysBefore": 7, "closesHoursBefore": 12,
            "lifecycle": "open", "teacherName": "Meneer Bos",
            # What ElectiveOfferCopiesStamp writes on a live save: the next lesson and its places left,
            # the line Noor reads on her portal (pupil-books-support-lessons-and-mentor-talks).
            "nextLessonStartsAt": self.steunles["startsAt"], "nextLessonEndsAt": self.steunles["endsAt"],
            "nextLessonLocation": self.steunles["location"], "placesLeft": 6, "placesLeftLine": "Nog 6 plekken",
        })
        self.others = [p for p in self.havo3 if p is not self.noor]
        for p in self.others[:6]:
            self.b.add("elective-sign-up", {
                "offerId": offer["uuid"], "sessionId": self.steunles["uuid"], "timetableSessionRef": None, "learnerId": p["nc"],
                "status": "signed-up", "madeBy": p["nc"], "madeVia": "learner",
            })

    def add_mentor_talks(self) -> None:
        """Mentor talks: Tuesday 13 October after school and Thursday 15 October in the evening."""
        mentor_name = TEACHER_BY_ID[STORY_MENTOR][1]
        # Two evenings of talks every 20 minutes, Tuesday 16.10-19.10 and Thursday 18.30-21.30 (board vaartveld/LqRoleB,
        # "Mentorgesprekken volgende week").
        blocks = [(dt.date(2026, 10, 13), (16, 10), (19, 20)), (dt.date(2026, 10, 15), (18, 30), (21, 40))]
        talks = self.b.add("conference-round", {
            "name": "Mentorgesprekken 3HV-B, oktober 2026", "cohortIds": [self.h4b["uuid"]], "teacherIds": [STORY_MENTOR],
            "slotDurationMinutes": 10, "bufferMinutes": 10,
            "bookingOpensAt": stamp(TODAY, 7, 50),
            # Booking closes the evening before the first talks, so a set loaded on a
            # Saturday or Sunday (which shifts to the week before) can still be booked.
            "bookingClosesAt": stamp(dt.date(2026, 10, 12), 23, 59),
            "invitedLearnerIds": list(self.h4b["learnerIds"]), "invitedLearnerRefs": self.learner_refs,
            "bookingMode": "direct", "maxBookingsPerChild": 1, "lifecycle": "booking-open",
            # Noor books her own talk; her father gets a notice (pupil-books-support-lessons-and-mentor-talks).
            "pupilMayBook": True,
            # The message every invited pupil reads in her Berichten, with "Kies een tijd" under it
            # (board vaartveld/Berichten). Weekdays only: a load moves the dates by whole weeks.
            "invitationSubject": "Kies een tijd voor het mentorgesprek",
            "invitationText": "Hoi, volgende week zijn de mentorgesprekken. We praten tien minuten over hoe het gaat, "
                              "samen met je vader of moeder. Kies een tijd die jullie past: dinsdag na school of "
                              "donderdag in de avond. Kiezen kan tot en met maandag.",
            "invitationSender": f"{mentor_name}, je mentor",
            "evenings": [{"date": d.isoformat(), "from": f"{sh:02d}:{sm:02d}", "until": f"{eh:02d}:{em:02d}"}
                         for d, (sh, sm), (eh, em) in blocks],
        })
        self.b.add("teacher-availability", {
            "conferenceRoundId": talks["uuid"], "teacherId": STORY_MENTOR,
            "blocks": [{"startsAt": stamp(d, *s), "endsAt": stamp(d, *e)} for d, s, e in blocks], "lifecycle": "submitted",
        })
        # Sixteen of the 27 have a time (the mentor's tile and card read "16 van 27 gepland"): Tuesday 16.10 and
        # Thursday 18.50 by the parents of two classmates first, then fourteen more, booked by a parent or, every
        # third one, by the pupil herself. Tuesday 16.30 stays free for Noor's story; 11 pupils still have to choose.
        tue, thu = dt.date(2026, 10, 13), dt.date(2026, 10, 15)
        taken = {(tue, 16, 10): (self.others[0], stamp(TODAY, 8, 5), "guardian"),
                 (thu, 18, 50): (self.others[1], stamp(TODAY, 9, 40), "guardian")}
        more = [(tue, 16, 50), (tue, 17, 10), (tue, 17, 30), (tue, 17, 50), (tue, 18, 30), (tue, 18, 50), (tue, 19, 10),
                (thu, 18, 30), (thu, 19, 50), (thu, 20, 10), (thu, 20, 30), (thu, 20, 50), (thu, 21, 10), (thu, 21, 30)]
        for index, (key, pupil) in enumerate(zip(more, self.others[2:])):
            taken[key] = (pupil, stamp(TODAY, 10 + index // 4, (index % 4) * 15), "pupil" if index % 3 == 2 else "guardian")
        for day, (sh, sm), (eh, em) in blocks:
            start = dt.datetime(day.year, day.month, day.day, sh, sm, tzinfo=AMS)
            end_of_block = dt.datetime(day.year, day.month, day.day, eh, em, tzinfo=AMS)
            while start + dt.timedelta(minutes=10) <= end_of_block:
                end = start + dt.timedelta(minutes=10)
                slot = {
                    "conferenceRoundId": talks["uuid"], "teacherId": STORY_MENTOR, "teacherName": mentor_name,
                    "startsAt": start.isoformat(), "endsAt": end.isoformat(),
                    "slotLabel": f"{start:%d-%m-%Y %H:%M}-{end:%H:%M}, {mentor_name}",
                    "eligibleLearnerRefs": self.learner_refs, "location": "Lokaal 1.12", "lifecycle": "free",
                    "pupilMayBook": True,
                }
                booked = taken.get((day, start.hour, start.minute))
                if booked is not None:
                    pupil, at, by = booked
                    slot.update({"learnerId": pupil["nc"], "learnerRef": pupil["profile_obj"]["uuid"],
                                 "bookedAt": at, "lifecycle": "booked"})
                    if by == "guardian":
                        slot["guardianRef"] = pupil["guardians"][0]["uuid"]
                self.b.add("conference-slot", slot)
                start = end + dt.timedelta(minutes=10)

    def add_school_calendar(self) -> None:
        """The school calendar."""
        events = [
            ("Mentorgesprekken", "2026-10-13", "2026-10-15", "event", None,
             "Op dinsdag 13 oktober na school en donderdag 15 oktober in de avond. Kies een tijd in Mijn Zuiddrecht."),
            ("Vakantie", "2026-10-17", "2026-10-25", "other", None, "De school is dicht."),
            ("Informatieavond profielkeuze, klas 3", "2026-11-03T19:30:00+01:00", "2026-11-03T21:00:00+01:00", "event", None,
             "Voor leerlingen van klas 3 havo en vwo en hun ouders, in de aula. Je hoort hoe de profielkeuze gaat en wat je met elk profiel kunt."),
            ("Toetsweek 1, bovenbouw", "2026-11-09", "2026-11-13", "other", [self.h4b],
             "Het toetsrooster staat in Mijn Zuiddrecht. Kijk goed welke toetsen meetellen voor je schoolexamen."),
        ]
        for title, starts, ends, kind, groups, description in events:
            self.b.add("school-event", {
                "title": title, "description": description, "startsAt": starts, "endsAt": ends, "kind": kind,
                "audience": "groups" if groups else "school", "schoolId": self.school["uuid"],
                "cohortIds": [g["uuid"] for g in groups or []],
            })

    def add_homework_and_tests(self) -> None:
        """Homework and tests: the class's work, named for every pupil of 3HV-B."""
        for s, title, due, hour, comp_id, instructions in STORY_HOMEWORK:
            session = self.lesson_on.get((dt.date.fromisoformat(due[:10]), hour)) if hour else None
            self.b.add("assignment", {
                "title": title, "instructions": instructions, "courseId": self.courses[s]["uuid"],
                "sessionId": session["uuid"] if session else None, "cohortId": self.h4b["uuid"],
                "curriculumPlanComponentId": comp_id, "dueAt": due, "maxPoints": 10,
                "allowLateSubmission": comp_id is None, "lifecycle": "published",
                # What AssignmentLearnerRefsStamp writes on a live save: the group's pupils.
                "learnerRefs": list(self.learner_refs),
            })

    def add_rest_of_week(self) -> None:
        """The rest of the week: a timetable on every school day (portal proof run 3)."""
        # Written last, so every session above keeps its uuid. The load moves the week to the week it runs in, so her
        # overview's "Je rooster vandaag" has lessons from Monday to Friday.
        for offset, hours in H4B_WEEK.items():
            day = TODAY + dt.timedelta(days=offset)
            for hour, s, code in hours:
                self.lesson(day, hour, s, code, "scheduled")


# Where Fenna's own work stands on her homework, as board vaartveld/MyOverview draws it:
# (title, submittedAt, lifecycle). Leesverslag inleveren stays open: she saved it as a draft, which
# board vaartveld/HandIn lists under "Je inleveringen" as Concept with its Inleveren button.
FENNA_HAND_INS = [
    ("Paragraaf 3.2, opgave 14 tot en met 22", stamp(dt.date(2026, 10, 4), 19, 40), "submitted"),
    ("Hoofdstuk 2, opgave 8 tot en met 15", stamp(dt.date(2026, 10, 3), 16, 5), "late"),
    ("Leesverslag inleveren", None, "draft"),
]


# Pieter Jansen's other lessons of Monday 5 October, as board vaartveld/LqToday draws the teacher's day: his
# Nederlands in three more of his groups, all in his own room, with the 3rd hour free between them. 3HV-B's
# 1st hour (Nederlands) and 6th hour (mentor hour) are written with the story's Monday. Each group is a class of
# 2026-2027 made from a class he teaches Nederlands in 2025-2026, the way 3HV-B is made from 3H1:
# lesson hour, the class of 2025-2026, the class of 2026-2027.
TEACHER_DAY = [(2, "5V1", "5V2"), (4, "4V1", "4V2"), (5, "4H1", "4H2")]


def add_teacher_day(b: Builder, courses: dict) -> None:
    """The story teacher's other groups and their lessons on the story Monday (board vaartveld/LqToday, Mijn lessen vandaag).

    Each class of 2026-2027 takes over its 2025-2026 class's pupils, teachers and subject teacher assignments
    (so Nederlands is his), and its pupils' enrolment moves to it as 3HV-B's does: last year's is completed.
    Nothing is marked: the 2nd hour is still to fill in, the 4th and 5th are to come. Added last and draws no
    random number, so no earlier uuid or value moves.
    """
    by_name = {c["name"]: c for c in b.buckets["cohort"]}
    room = next(r for r in b.buckets["room"] if r["name"] == "Lokaal 1.12")
    for hour, source, name in TEACHER_DAY:
        old = by_name[source]
        assert STORY_MENTOR in old["teacherIds"], f"{STORY_MENTOR} teaches {source}"
        group = b.add("cohort", {
            **{key: old[key] for key in ("programmeId", "courseId", "period", "lifecycle", "locationId", "kind", "programmeYear")},
            "name": name, "teacherIds": list(old["teacherIds"]), "learnerIds": list(old["learnerIds"]),
            "academicYear": STORY_YEAR, "teacherAssignments": [dict(t) for t in old.get("teacherAssignments") or []],
            "notes": f"De klas van {STORY_YEAR}, met de leerlingen van {source}.",
        })
        for enrolment in [e for e in b.buckets["enrolment"] if e.get("cohortId") == old["uuid"] and e.get("lifecycle") == "active"]:
            enrolment["lifecycle"] = "completed"
            b.add("enrolment", {
                **{key: enrolment[key] for key in ("learnerId", "learnerRef", "courseId", "inschrijvingDate", "volgnummer", "locationId", "leerjaar")},
                "source": "system", "cohortId": group["uuid"], "cohortName": name, "lifecycle": "active",
            })
        for assignment in [a for a in b.buckets["subjectteacherassignment"] if a["cohortId"] == old["uuid"]]:
            b.add("subjectteacherassignment", {"cohortId": group["uuid"], "courseId": assignment["courseId"], "teacherId": assignment["teacherId"]})
        (sh, sm), (eh, em) = BELL[hour - 1]
        b.add("session", {
            "cohortId": group["uuid"], "courseId": courses["NE"]["uuid"], "title": SUBJECTS["NE"][0],
            "startsAt": stamp(TODAY, sh, sm), "endsAt": stamp(TODAY, eh, em),
            "location": room["name"], "roomId": room["uuid"], "lifecycle": "scheduled", "lessonHour": hour,
        })

def add_mentor_group_day(b: Builder) -> None:
    """3HV-B's Monday as its mentor reads it (board vaartveld/LqRoleB, Vandaag in H4b).

    Economie's 3rd hour moved from Lokaal 1.08 to 0.21, so it carries the room it left, as SessionMoveNoticeHandler
    writes it ("Niet in Lokaal 1.08"). The mentor's own 1st hour of Nederlands is filled in: every pupil not already
    marked is present, beside Lucas van Dijk's absence (add_board_pupils), so the line reads "26 aanwezig, Lucas
    afwezig". Added last and draws no random number, so no earlier uuid or value moves.
    """
    h4b = next(c for c in b.buckets["cohort"] if c["name"] == "3HV-B")
    monday = [s for s in b.buckets["session"] if s["cohortId"] == h4b["uuid"] and s["startsAt"].startswith(TODAY.isoformat())]
    economie = next(s for s in monday if s.get("lessonHour") == 3)
    assert economie["title"] == "Economie" and economie["changeReasonKind"] == "room-unavailable"
    economie["movedFromRoom"] = "Lokaal 1.08"
    first = next(s for s in monday if s.get("lessonHour") == 1)
    marked = {r["learnerId"] for r in b.buckets["attendance-record"] if r["sessionId"] == first["uuid"]}
    profiles = {p["ncUserId"]: p for p in b.buckets["learner-profile"]}
    for nc in h4b["learnerIds"]:
        if nc in marked:
            continue
        b.add("attendance-record", {
            "sessionId": first["uuid"], "learnerId": nc, "learnerRef": profiles[nc]["uuid"], "cohortId": h4b["uuid"],
            "status": "present", "minutesAttended": LESSON, "markedBy": STORY_MENTOR, "markedAt": stamp(TODAY, 8, 40),
            "markedVia": "teacher",
        })


def add_colleague_note(b: Builder) -> None:
    """A colleague's note on a pupil of 3HV-B, the row board vaartveld/LqRoleB draws under Van ouders en collega's.

    The 3HV-B teacher of the steunles's subject writes on the day of the story that the first pupil signed up for
    Tuesday's steunles comes to it tomorrow (team-visible, so the mentor reads it on her Today). Added last and draws
    no random number, so no earlier uuid or value moves.
    """
    h4b = next(c for c in b.buckets["cohort"] if c["name"] == "3HV-B")
    offer = next(o for o in b.buckets["elective-offer"] if o["name"] == "Steunles wiskunde")
    teacher = next(a["teacherId"] for a in b.buckets["subjectteacherassignment"]
                   if a["cohortId"] == h4b["uuid"] and a["courseId"] == offer["courseId"])
    assert teacher != STORY_MENTOR, teacher
    sign_up = next(s for s in b.buckets["elective-sign-up"] if s["offerId"] == offer["uuid"] and s["sessionId"] == offer["sessionIds"][0])
    pupil = next(p for p in b.buckets["learner-profile"] if p["ncUserId"] == sign_up["learnerId"])
    assert pupil["ncUserId"] in h4b["learnerIds"], pupil["ncUserId"]
    b.add("dossier-note", {
        "learnerId": pupil["ncUserId"], "authorId": teacher, "date": TODAY.isoformat(), "category": "observation",
        "body": f"{pupil['givenName']} {pupil['familyName']} komt morgen naar de steunles.",
        "confidentiality": "team-visible", "careTeamUserIds": [ZORG, STORY_MENTOR],
    })




def add_teacher_notes_on_fenna(b: Builder) -> None:
    """Board vaartveld/LqDetail 'Notities van docenten' (alleen zichtbaar voor het team): two team-visible notes on
    Fenna de Jong in the week before the story Monday. Her wiskunde A teacher writes on Thursday 1 October that she
    gets stuck on chapter 2's formulas and the Tuesday steunles would help (her 4,7 on the chapter 1 and 2 test);
    her mentor writes on Friday 2 October that they talked after the lesson and Fenna goes to the steunles and wants
    to talk about it at the mentor talk. Added last and draws no random number, so no earlier uuid or value moves.
    """
    fenna = next(p for p in b.buckets["learner-profile"] if (p.get("givenName"), p.get("familyName")) == ("Fenna", "de Jong"))
    care_team = [ZORG, STORY_MENTOR]
    b.add("dossier-note", {
        "learnerId": fenna["ncUserId"], "authorId": STORY_TEACHERS["WA"], "date": "2026-10-01", "category": "observation",
        "body": "Fenna werkt hard, maar loopt vast op de formules uit hoofdstuk 2. De steunles op dinsdag zou haar helpen.",
        "confidentiality": "team-visible", "careTeamUserIds": care_team,
    })
    b.add("dossier-note", {
        "learnerId": fenna["ncUserId"], "authorId": STORY_MENTOR, "date": "2026-10-02", "category": "conversation",
        "body": "Na de les met Fenna gesproken. Ze gaat dinsdag naar de steunles en wil het er in het mentorgesprek over hebben.",
        "confidentiality": "team-visible", "careTeamUserIds": care_team,
    })

# The share of each class that has chosen a mentor-talk time on the story Monday: a head's Today reads the school's
# talks as board vaartveld/LqRoleC draws them ("214 van 342 gesprekken gepland", 63%).
SCHOOL_TALKS_PLANNED = 0.63
# The two talk evenings of the school round, as 3HV-B's (Tuesday 13 and Thursday 15 October 2026).
SCHOOL_TALK_DAYS = ((dt.date(2026, 10, 13), (15, 30)), (dt.date(2026, 10, 15), (18, 0)))


def add_school_talks(b: Builder) -> None:
    """The mentor-talk round of every other class (board vaartveld/LqRoleC, "Mentorgesprekken 13 en 15 oktober").

    One round per class of the school year the head opens, held by its mentor (the primary teacher), open for
    booking by the parents until Friday 9 October: one ten-minute time per pupil, half on Tuesday 13 October from 15.30 and half on
    Thursday 15 October from 18.00, the first 63% of the class chosen. Added last and draws no random number, so no
    earlier uuid or value moves. 3HV-B keeps its own round, the only one in which pupils book themselves, so
    3HV-A, whose pupils are 3HV-B's, gets none: Noor's story sees no second round.
    """
    refs = {p["ncUserId"]: p["uuid"] for p in b.buckets["learner-profile"] if p.get("ncUserId")}
    guardian_of = {p["ncUserId"]: (p.get("guardianRefs") or [None])[0] for p in b.buckets["learner-profile"] if p.get("ncUserId")}
    story = {p for c in b.buckets["cohort"] if c["name"] == "3HV-B" for p in c["learnerIds"]}
    classes = [c for c in b.buckets["cohort"]
               if c.get("kind") == "teaching" and c.get("academicYear") == "2025-2026" and c.get("lifecycle") == "active"
               and not story & set(c["learnerIds"])]
    for index, cohort in enumerate(classes):
        mentor = next(a["teacherId"] for a in cohort["teacherAssignments"] if a["role"] == "primary")
        mentor_name = TEACHER_BY_ID[mentor][1]
        pupils = list(cohort["learnerIds"])
        pupil_refs = [refs[p] for p in pupils if p in refs]
        room = f"Lokaal {STORY_ROOMS[index % len(STORY_ROOMS)]}"
        talks = b.add("conference-round", {
            "name": f"Mentorgesprekken {cohort['name']}, oktober 2026", "cohortIds": [cohort["uuid"]], "teacherIds": [mentor],
            "slotDurationMinutes": 10, "bufferMinutes": 0,
            "bookingOpensAt": stamp(TODAY - dt.timedelta(days=7), 8, 0),
            "bookingClosesAt": stamp(TODAY + dt.timedelta(days=4), 23, 59),
            "invitedLearnerIds": pupils, "invitedLearnerRefs": pupil_refs,
            "bookingMode": "direct", "maxBookingsPerChild": 1, "lifecycle": "booking-open", "pupilMayBook": False,
            "invitationSubject": "Kies een tijd voor het mentorgesprek",
            "invitationText": "Volgende week zijn de mentorgesprekken. We praten tien minuten over hoe het gaat met uw kind. "
                              "Kies een tijd op dinsdag of donderdag. Kiezen kan tot en met vrijdag.",
            "invitationSender": f"{mentor_name}, je mentor",
            "evenings": [{"date": day.isoformat(), "from": f"{h:02d}:{m:02d}", "until": None} for day, (h, m) in SCHOOL_TALK_DAYS],
        })
        chosen = round(len(pupils) * SCHOOL_TALKS_PLANNED)
        half = (len(pupils) + 1) // 2
        for number, pupil in enumerate(pupils):
            day, (hour, minute) = SCHOOL_TALK_DAYS[0 if number < half else 1]
            start = dt.datetime(day.year, day.month, day.day, hour, minute, tzinfo=AMS) + dt.timedelta(minutes=10 * (number % half))
            end = start + dt.timedelta(minutes=10)
            slot = {
                "conferenceRoundId": talks["uuid"], "teacherId": mentor, "teacherName": mentor_name,
                "startsAt": start.isoformat(), "endsAt": end.isoformat(),
                "slotLabel": f"{start:%d-%m-%Y %H:%M}-{end:%H:%M}, {mentor_name}",
                "eligibleLearnerRefs": pupil_refs, "location": room, "lifecycle": "free", "pupilMayBook": False,
            }
            if number < chosen and pupil in refs:
                slot.update({"learnerId": pupil, "learnerRef": refs[pupil], "lifecycle": "booked", "guardianRef": guardian_of[pupil],
                             "bookedAt": stamp(TODAY - dt.timedelta(days=3 - number % 3), 19, 10 * (number % 6))})
            b.add("conference-slot", slot)
        for evening in talks["evenings"]:
            evening["until"] = f"{(dt.datetime(2026, 1, 1, *[int(x) for x in evening['from'].split(':')]) + dt.timedelta(minutes=10 * half)):%H:%M}"


def add_hand_in_states(b: Builder) -> None:
    """Fenna's hand-ins of week 41: one on time, one late and one draft (homework-reads-where-her-work-stands, vaartveld/HandIn).

    Added last, so no earlier submission moves its uuid.
    """
    fenna = next(p for p in b.buckets["learner-profile"]
                 if p.get("givenName") == "Fenna" and p.get("familyName") == "de Jong")
    for title, submitted_at, lifecycle in FENNA_HAND_INS:
        assignment = next(a for a in b.buckets["assignment"] if a["title"] == title)
        row = {
            "assignmentId": assignment["uuid"], "learnerIds": [fenna["ncUserId"]], "learnerRefs": [fenna["uuid"]],
            "learnerRef": fenna["uuid"], "attachmentRefs": [],
        }
        if submitted_at is not None:
            # A draft is not handed in yet, so it has no submittedAt (as the Betoog drafts).
            row["submittedAt"] = submitted_at
        row.update({"isLate": lifecycle == "late", "markerIds": [], "lifecycle": lifecycle})
        b.add("submission", row)


def add_next_steunles(b: Builder) -> None:
    """The steunles of the next Tuesday, so a load on any day of the week has a lesson to sign up for.

    The steunles is "elke dinsdag"; with only Tuesday 6 October, a set loaded on a Wednesday (the
    load moves the week to the week it runs in) has no next lesson, so the offer carries no places
    and Fenna reads no "Nog 12 plekken". Written last, so every session above keeps its uuid.
    """
    offer = next(o for o in b.buckets["elective-offer"] if o["name"] == "Steunles wiskunde")
    first = next(s for s in b.buckets["session"] if s["uuid"] == offer["sessionIds"][0])
    week = dt.timedelta(days=7)
    lesson = b.add("session", {
        **{key: first[key] for key in ("cohortId", "courseId", "title", "location", "roomId")},
        "startsAt": (dt.datetime.fromisoformat(first["startsAt"]) + week).isoformat(),
        "endsAt": (dt.datetime.fromisoformat(first["endsAt"]) + week).isoformat(),
        "lifecycle": "scheduled",
    })
    offer["sessionIds"].append(lesson["uuid"])


def add_extra_steunles(b: Builder) -> None:
    """An extra steunles before the test, Thursday 8 October, 8th hour, with all 12 places taken.

    Board vaartveld/Detail lists the steunles per date: Tuesday with places left and its sign-up,
    Thursday's extra lesson full ("Deze steunles is vol"). Fenna is not on it; twelve other pupils
    of her group are. Written after add_next_steunles, so every object above keeps its uuid. The
    lesson rows her page reads (elective-lesson) are written by the load, not by this set.
    """
    offer = next(o for o in b.buckets["elective-offer"] if o["name"] == "Steunles wiskunde")
    first = next(s for s in b.buckets["session"] if s["uuid"] == offer["sessionIds"][0])
    two_days = dt.timedelta(days=2)
    extra = b.add("session", {
        **{key: first[key] for key in ("cohortId", "courseId", "location", "roomId")},
        "title": "Extra steunles voor de toets",
        "startsAt": (dt.datetime.fromisoformat(first["startsAt"]) + two_days).isoformat(),
        "endsAt": (dt.datetime.fromisoformat(first["endsAt"]) + two_days).isoformat(),
        "lifecycle": "scheduled",
    })
    offer["sessionIds"].append(extra["uuid"])
    group = next(c for c in b.buckets["cohort"] if c["uuid"] == offer["eligibleCohortIds"][0])
    others = [nc for nc in group["learnerIds"] if nc != FILED_LEARNER]
    for nc in others[:offer["capacityPerLesson"]]:
        b.add("elective-sign-up", {
            "offerId": offer["uuid"], "sessionId": extra["uuid"], "timetableSessionRef": None, "learnerId": nc,
            "status": "signed-up", "madeBy": nc, "madeVia": "learner",
        })


def add_boards(b: Builder, courses: dict) -> None:
    """One record for each learniq detail board the rest of the set has no row for
    (identity.conduction.nl/screens): a grade scale with bands (LqGradeScale),
    toetsweek 2 (LqCoTestWeek), a decided fraud case (LqExCase), a voluntary
    school trip (LqSchoolCosts) and a confidential note by the school's
    confidential counsellor (LqCareNote). Dated in the story's autumn, so the
    load moves them with the story week. Runs after the story and draws no
    random number, so no earlier uuid moves; the only earlier values it edits
    are the names of the fraud case's pupil and his mother."""
    b.add("grade-scale", {
        "name": "Havo/vwo bovenbouw, 1 tot 10", "kind": "numeric", "min": 1, "max": 10, "passThreshold": 5.5,
        "roundingRule": "half-up-1dp", "lifecycle": "active",
        "bands": [
            {"bandId": "onvoldoende", "label": "Onvoldoende", "minValue": 1, "maxValue": 5.4, "pass": False},
            {"bandId": "voldoende", "label": "Voldoende", "minValue": 5.5, "maxValue": 6.9, "pass": True},
            {"bandId": "ruim-voldoende", "label": "Ruim voldoende tot goed", "minValue": 7, "maxValue": 8.4, "pass": True},
            {"bandId": "zeer-goed", "label": "Zeer goed", "minValue": 8.5, "maxValue": 10, "pass": True},
        ],
    })

    by_name = {c["name"]: c for c in b.buckets["cohort"]}
    b.add("exam-period", {
        "name": "Toetsweek 2", "startsOn": "2026-12-07", "endsOn": "2026-12-11",
        "cohortIds": [by_name[n]["uuid"] for n in ["2A", "2B", "3HV-A", "3V1", "3HV-B", "4H1", "4V1"]],
        "courseIds": [courses[s]["uuid"] for s in ["NE", "EN", "FA", "WA", "WB", "GS", "AK", "EC", "BI", "NA", "LO"]],
        "lifecycle": "planning",
    })

    # The pupil's first SE grade in wiskunde B in vwo 6 is the result the commission annuls.
    v6 = by_name["6V1"]["uuid"]
    grade = next(g for g in b.buckets["grade-entry"]
                 if g["cohortId"] == v6 and g["courseId"] == courses["WB"]["uuid"] and g["componentId"] == "se1")
    # He and his mother carry the names LqExCase draws: Sem Bakker.
    profiles = {p["uuid"]: p for p in b.buckets["learner-profile"]}
    accused = profiles[grade["learnerRef"]]
    old_given = accused["givenName"]
    accused.update({"givenName": "Sem", "familyName": "Bakker"})
    for ref in accused["guardianRefs"]:
        profiles[ref]["familyName"] = "Bakker"
    for card in b.buckets["report-card"]:
        if card["learnerId"] == accused["ncUserId"]:
            card["mentorComment"] = card["mentorComment"].replace(old_given, "Sem")
    b.add("fraud-case", {
        "reporterId": "vo-docent-03", "accusedLearnerId": grade["learnerRef"], "accusedLearnerUserId": grade["learnerId"],
        "sourceKind": "manual", "contestedGradeEntryId": grade["uuid"],
        "allegation": ("Tijdens het schoolexamen lag onder het rekenmachinedeksel een briefje met formules voor "
                       "differentiëren. Het briefje is ingenomen en gefotografeerd."),
        "reportedAt": "2026-09-12T10:05:00+02:00", "hearingDate": "2026-09-26T15:30:00+02:00",
        "hearingRecords": [{
            "heldAt": "2026-09-26T15:30:00+02:00",
            "attendees": [grade["learnerId"], "vo-examensecretaris-01", "vo-decaan-02"],
            "notes": "De leerling erkent dat het briefje van hem was. Verslag gelezen en voor gezien getekend.",
            "evidenceRefs": [],
        }],
        "verdict": "fraud-proven",
        "decisionRationale": ("Het briefje lag binnen handbereik en bevatte stof uit dit examen. De leerling erkende in de "
                              "hoorzitting dat het van hem was. De commissie houdt de melding staande."),
        "decidedBy": "vo-examensecretaris-01", "decidedAt": "2026-10-03T12:00:00+02:00",
        "sanctionType": "grade-annulment", "sanctionScope": "single-assessment",
        "appealDeadline": "2026-10-17T23:59:00+02:00", "appealLodged": False, "lifecycle": "decided",
    })

    b.add("fee-item", {
        "name": "Werkweek Ardennen 4 havo", "kind": "school-trip", "amount": 285.0, "currency": "EUR", "voluntary": True,
        "description": "Vijf dagen Durbuy met kanoën, een mountainbiketocht en een bezoek aan Bastenaken.",
        "taxPosture": "education-exempt", "linkedCohortId": by_name["4H1"]["uuid"], "academicYear": STORY_YEAR,
        "validFrom": "2026-09-01", "validUntil": "2027-03-15", "lifecycle": "active",
    })

    counsellor = b.add("staff", {
        "name": "Pieter Jansen", "ncUserId": "vo-vertrouwenspersoon-01", "roles": ["teacher", "confidential-counsellor"],
        "qualifications": ["eerstegraads bevoegdheid geschiedenis", "vertrouwenspersoon leerlingen"],
        "workingDays": ["monday", "tuesday", "thursday"],
    })
    b.add("confidential-note", {
        "title": "Pesten in de kleedkamer, onderbouw",
        "note": ("Tweede gesprek met de melder. Het pesten gebeurt vooral na de gymles, als de docent al weg is. De melder "
                 "wil niet dat de mentor het nu al weet. Afgesproken: over twee weken opnieuw praten; als het dan doorgaat, "
                 "bespreek ik met de melder wie we erbij halen."),
        "authorId": counsellor["ncUserId"], "participantIds": ["vo-zorgcoordinator-01"], "status": "open",
        "destroyAfter": "2027-07-01",
    })


# The 3HV-B pupils the boards draw, given to classmates of Fenna who carry no other story:
# (pupil, given name, family name, the guardians' given names in the order the set holds them). Daan's
# father is Jeroen Visser, as LqCareSupport draws him.
BOARD_PUPILS = [
    ("vo-leerling-118", "Daan", "Visser", ["Samira", "Jeroen"]),
    ("vo-leerling-126", "Lucas", "van Dijk", ["Esther", "Bas"]),
    ("vo-leerling-129", "Julia", "Peters", ["Iris", "Hasan"]),
]


def add_board_pupils(b: Builder, courses: dict) -> None:
    """The records the 3HV-B detail boards draw (identity.conduction.nl/screens):
    Daan Visser's care note and support request (LqNote, LqDossierTimeline,
    LqCareSupport), Julia Peters's concept 8,2 for Nederlands (LqGrade),
    Lucas van Dijk's unexcused absence (LqAttendanceRecord), the class's Biologie and
    Nederlands tests (LqTestSettings, LqLearnerTakeTest, LqMarkTest),
    Betoog schrijven with its submissions and marks (LqAssignment,
    LqAssessors, LqMarkSubmission), Emma de Vries after her intake in
    the 2027-2028 round (LqCoRegistration), the school's own 8-hour threshold
    (LqAbsenceThreshold), Biologie 3 tweetalig (LqCourseSettings) and the
    Meldcode (LqCfObligation). Runs after the board layer and draws no random
    number, so no earlier uuid moves; the only earlier values it edits are the
    names of three classmates and their parents, and one component on the
    Nederlands toetsplan of 3HV-B.

    @spec openspec/changes/vo-board-records-for-the-pupil-boards/specs/example-sets/spec.md
    """
    h4b = next(c for c in b.buckets["cohort"] if c["name"] == "3HV-B")
    profiles = {p["ncUserId"]: p for p in b.buckets["learner-profile"]}
    by_ref = {p["uuid"]: p for p in b.buckets["learner-profile"]}
    pupils = {}
    for nc, given, family, guardians in BOARD_PUPILS:
        profile = profiles[nc]
        assert nc in h4b["learnerIds"] and not any(
            q is not profile and set(q.get("guardianRefs") or []) & set(profile["guardianRefs"]) for q in profiles.values()
        ), nc
        old_given = profile["givenName"]
        profile.update({"givenName": given, "familyName": family})
        for ref, guardian_given in zip(profile["guardianRefs"], guardians, strict=True):
            by_ref[ref].update({"givenName": guardian_given, "familyName": family})
        for card in b.buckets["report-card"]:
            if card["learnerId"] == nc:
                card["mentorComment"] = card["mentorComment"].replace(old_given, given)
        pupils[given] = profile
    daan, lucas, julia = pupils["Daan"], pupils["Lucas"], pupils["Julia"]
    fenna = next(p for p in b.buckets["learner-profile"] if (p.get("givenName"), p.get("familyName")) == ("Fenna", "de Jong"))
    sessions = {(s["startsAt"], s["title"]): s for s in b.buckets["session"] if s["cohortId"] == h4b["uuid"]}
    monday_ne = sessions[(stamp(TODAY, 8, 30), "Nederlands")]

    # --- Daan: the mentor's notes and the zorgcoordinator's support request -------------------------------
    care_team = [ZORG, STORY_MENTOR]
    b.add("dossier-note", {
        "learnerId": daan["ncUserId"], "authorId": STORY_MENTOR, "date": "2026-09-02", "category": "conversation",
        "body": "Kennismaking mentor. Start leerjaar 3 goed verlopen, Daan wil havo halen.",
        "confidentiality": "team-visible", "careTeamUserIds": care_team,
    })
    b.add("dossier-note", {
        "learnerId": daan["ncUserId"], "authorId": STORY_MENTOR, "date": "2026-10-02", "category": "concern",
        "body": ("Daan oogt al twee weken moe en teruggetrokken. Hij zit in de pauze alleen en levert zijn werk later in "
                 "dan eerst. Vandaag besproken met de zorgcoördinator. Afgesproken: ik plan volgende week een gesprek "
                 "met zijn ouders, zij sluit aan."),
        "confidentiality": "care-team-only", "careTeamUserIds": care_team,
    })
    b.add("support-request", {
        "learnerId": daan["ncUserId"], "raisedBy": ZORG, "supportDomain": "Gedrag en sociaal-emotionele ontwikkeling",
        "description": ("Een kleinere groep met vaste begeleiding. Daan raakt in de klas snel overprikkeld en loopt dan "
                        "weg uit de les, de laatste weken bijna dagelijks."),
        "urgency": "high", "lifecycle": "in-deliberation",
    })

    # --- Lucas: absent without notice at Monday's Nederlands, and the call home --------------------------------
    b.add("attendance-record", {
        "sessionId": monday_ne["uuid"], "learnerId": lucas["ncUserId"], "learnerRef": lucas["uuid"], "cohortId": h4b["uuid"],
        "status": "absent-unexcused", "minutesAttended": 0, "markedBy": STORY_MENTOR, "markedAt": stamp(TODAY, 13, 12),
        "markedVia": "teacher", "absenceReasonKind": "other", "lesuren": 1,
        "reason": "Niet gemeld. Moeder gebeld om 13:30: hij was bij de huisarts. Zij meldt het alsnog via het ouderportaal.",
    })
    b.add("dossier-note", {
        "learnerId": lucas["ncUserId"], "authorId": STORY_MENTOR, "date": TODAY.isoformat(), "category": "phone-call-home",
        "body": "Moeder gebeld over de afwezigheid bij Nederlands. Lucas was bij de huisarts; zij meldt het alsnog via het ouderportaal.",
        "confidentiality": "team-visible", "careTeamUserIds": care_team,
    })

    # --- Julia: the grammar test's 8,2, entered as a concept on the Nederlands toetsplan ------------------------
    plan = next(p for p in b.buckets["curriculum-plan"] if p["name"] == f"Toetsplan nederlands 3HV-B, {STORY_YEAR}")
    plan["components"].append({"componentId": "toets-h1-grammatica", "label": "Toets hoofdstuk 1, grammatica", "weight": 2,
                               "period": "1", "kind": "assessment"})
    b.add("grade-entry", {
        "learnerId": julia["ncUserId"], "learnerRef": julia["uuid"], "curriculumPlanId": plan["uuid"],
        "componentId": "toets-h1-grammatica", "courseId": courses["NE"]["uuid"], "courseName": courses["NE"]["name"],
        "cohortId": h4b["uuid"], "sourceKind": "manual", "value": 8.2, "gradeScaleId": b.buckets["grade-scale"][0]["uuid"],
        "weight": 2, "period": "1", "grader": STORY_MENTOR, "gradedAt": stamp(TODAY, 15, 42), "visibleFrom": None,
        "comment": "Sterk werk bij de zinsontleding. Let bij de werkwoordspelling op de voltooid deelwoorden.",
        "lifecycle": "concept",
    })

    # --- tests of 3HV-B: Biologie open this week and next week, Monday's Nederlands test closed -----------------
    b.add("exam", {
        "title": "Toets hoofdstuk 2: cellen", "description": "Digitale toets over hoofdstuk 2. Maak hem deze week in de les of thuis.",
        "courseId": courses["BI"]["uuid"], "cohortId": h4b["uuid"], "curriculumPlanComponentId": None, "itemSelectionMode": "fixed", "scoringScheme": "points",
        "timeLimitMinutes": 45, "maxAttempts": 1, "keepScore": "best",
        "availableFrom": stamp(TODAY, 8, 30), "availableUntil": stamp(dt.date(2026, 10, 9), 17, 0), "lifecycle": "published",
    })
    b.add("exam", {
        "title": "Toets hoofdstuk 3: erfelijkheid", "description": "In het toetslokaal, met de toegangscode van de docent.",
        "courseId": courses["BI"]["uuid"], "cohortId": h4b["uuid"], "curriculumPlanComponentId": None, "itemSelectionMode": "fixed", "shuffleItemOrder": True,
        "scoringScheme": "passMark", "passMark": 55, "timeLimitMinutes": 50, "maxAttempts": 1, "accessCode": "4KX-27Q",
        "availableFrom": stamp(dt.date(2026, 10, 13), 8, 30), "availableUntil": stamp(dt.date(2026, 10, 13), 10, 10),
        "lifecycle": "published",
    })
    b.add("exam", {
        "title": "Toets hoofdstuk 2, grammatica", "description": "Gemaakt in de les van maandag. De open vragen worden nagekeken.",
        "courseId": courses["NE"]["uuid"], "sessionId": monday_ne["uuid"], "cohortId": h4b["uuid"], "curriculumPlanComponentId": None, "itemSelectionMode": "fixed",
        "scoringScheme": "points", "timeLimitMinutes": 45, "maxAttempts": 1,
        "availableFrom": monday_ne["startsAt"], "availableUntil": monday_ne["endsAt"], "lifecycle": "closed",
    })

    # --- Betoog schrijven: two markers per submission, 14 handed in and 2 drafts -------------------------------
    learner_refs = [profiles[nc]["uuid"] for nc in h4b["learnerIds"]]
    markers = [STORY_MENTOR, STORY_TEACHERS["EN"]]
    betoog = b.add("assignment", {
        "title": "Betoog schrijven",
        "instructions": ("Schrijf een betoog van 600 tot 800 woorden over de stelling: de schooldag moet om 9:00 uur beginnen. "
                         "Gebruik minstens drie argumenten en weerleg een tegenargument. Lever een Word- of pdf-bestand in."),
        "courseId": courses["NE"]["uuid"], "sessionId": None, "cohortId": h4b["uuid"], "curriculumPlanComponentId": None,
        "dueAt": stamp(dt.date(2026, 10, 9), 17, 0), "maxPoints": 10, "allowLateSubmission": True,
        "markersPerSubmission": 2, "finalGradeRule": "manual", "peerReviewEnabled": True, "peerReviewersPerSubmission": 2,
        "peerReviewAllocationStrategy": "round-robin", "lifecycle": "published",
        # What AssignmentLearnerRefsStamp writes on a live save: the group's pupils.
        "learnerRefs": learner_refs,
    })
    writers = [fenna, daan] + [profiles[nc] for nc in h4b["learnerIds"] if profiles[nc] not in (fenna, daan, lucas)][:14]
    for i, writer in enumerate(writers):
        draft = i >= 14
        row = {"assignmentId": betoog["uuid"], "learnerIds": [writer["ncUserId"]], "learnerRefs": [writer["uuid"]],
               "learnerRef": writer["uuid"], "attachmentRefs": []}
        if writer is fenna:
            row.update({"submittedAt": stamp(dt.date(2026, 10, 6), 21, 14)})
        elif not draft:
            row.update({"submittedAt": stamp(TODAY + dt.timedelta(days=i % 3), 15 + i % 6, (i * 7) % 60)})
        row.update({"isLate": False, "markerIds": [] if draft else list(markers), "lifecycle": "draft" if draft else "submitted"})
        submission = b.add("submission", row)
        if writer is fenna:
            b.add("submission-mark", {
                "submissionId": submission["uuid"], "assignmentId": betoog["uuid"], "markerId": STORY_TEACHERS["EN"],
                "proposedGrade": 7.6, "feedbackText": "Duidelijk standpunt en goede argumenten. Het slot mag krachtiger.",
                "submittedAt": stamp(dt.date(2026, 10, 7), 10, 5), "submittedBy": STORY_TEACHERS["EN"], "lifecycle": "submitted",
            })
            b.add("submission-mark", {
                "submissionId": submission["uuid"], "assignmentId": betoog["uuid"], "markerId": STORY_MENTOR, "proposedGrade": 8.0,
                "feedbackText": ("Je standpunt is helder en je weerlegging over de bus is sterk. Let op je slot: vat samen in "
                                 "plaats van te herhalen."),
                "lifecycle": "draft",
            })

    # --- Emma de Vries: intake held in the 2027-2028 brugklas round ---------------------------------------------
    brugklas = next(p for p in b.buckets["programme"] if p["name"] == "Brugklas havo/vwo")
    round_ = b.add("admissions-round", {
        "name": "Brugklas 2027-2028", "kind": "vo-schooladvies-doorstroomtoets", "programmeId": brugklas["uuid"], "level": "vo",
        "academicYear": "2027-2028", "applicationDeadline": "2027-02-15", "mandatoryIntake": True, "capacity": 120,
        "lifecycle": "open",
    })
    b.add("admission", {
        "applicantGivenName": "Emma", "applicantFamilyName": "de Vries", "applicantBirthDate": "2015-05-14",
        "priorSchool": "Voorbeeldschool De Regenboog", "admissionsRoundId": round_["uuid"], "programmeId": brugklas["uuid"],
        "guardianGivenName": "Karin", "guardianFamilyName": "de Vries", "guardianEmail": "karin.devries@example.nl",
        "guardianPhone": "06-00012345", "submittedAuthLevel": "substantial",
        "intakeScheduledAt": "2027-02-16T11:00:00+01:00", "intakeConductedBy": STORY_MENTOR,
        "intakeNotes": "Gemotiveerd, leest veel, wil graag naar het tweetalig onderwijs.", "intakeCompleted": True,
        "schoolAdviceLevel": "havo", "progressionTestLevel": "vwo", "schoolAdviceAdjustedLevel": "vwo",
        "adjustmentMotivation": "Opgehoogd na de doorstroomtoets.", "submittedAt": "2027-02-02T20:02:00+01:00",
        "lifecycle": "intake-completed",
    })

    # --- the school's own threshold below the statutory 16 hours ----------------------------------------------
    b.add("attendance-threshold", {
        "name": "Vroeg signaal bij verzuim", "kind": "generic", "scope": "per-learner",
        "window": {"type": "rolling-weeks", "weeks": 4, "termId": None}, "metric": "unexcused-lesuren", "limit": 8,
        "lessonHourMinutes": LESSON,
        "onCross": {"notify": True, "notifyRoles": ["mentor"], "createFlag": True, "dataExchangeTarget": None},
        "active": True, "lifecycle": "active",
    })

    # --- the bilingual Biologie course, with its Dutch name beside the English one -----------------------------
    b.add("course", {
        "code": "BI-3TTO-2026", "name": "Biology 3 bilingual", "name_nl": "Biologie 3 tweetalig",
        "description": "Biologie in leerjaar 3 van het tweetalig onderwijs, in het Engels gegeven.", "level": "vo",
        "language": "en", "tags": ["voortgezet onderwijs", "tweetalig onderwijs"], "lifecycle": "published",
    })

    # --- the Meldcode: its own code is its slug, as in the company set ----------------------------------------
    b.add("regulation", {
        "slug": "MELDCODE", "name": "Meldcode huiselijk geweld en kindermishandeling",
        "description": ("Wie met leerlingen werkt, kent de stappen van de meldcode bij een vermoeden van huiselijk geweld "
                        "of kindermishandeling, en tekent elke twee jaar opnieuw."),
        "applicabilityCriteria": "Alle medewerkers met leerlingcontact, elke 24 maanden opnieuw.",
        "audienceScope": "all-employees", "requiresAnnualRenewal": False, "renewalCycleMonths": 24, "active": True,
        "ragRedThreshold": 70, "ragAmberThreshold": 90, "lifecycle": "published",
    })


# --- the lesson and store boards: Fenna's Biologie lesson, her Wednesday and the course store ---------------------
WEDNESDAY = TODAY + dt.timedelta(days=2)
# Biologie leerjaar 3 havo/vwo, as LqLearnerFollowLesson draws it: ten lessons, the third one with its blocks.
BIO_LESSONS = [
    ("Les 1: wat is leven?", "Je noemt de kenmerken van leven."),
    ("Les 2: de microscoop", "Je kent de onderdelen van een microscoop."),
    ("Les 3: cellen onder de microscoop", "Je ziet het verschil tussen een plantencel en een dierlijke cel."),
    ("Les 4: Celdeling", "Je beschrijft hoe een cel zich deelt."),
    ("Les 5: weefsels en organen", "Je legt uit hoe cellen samen weefsels en organen vormen."),
    ("Les 6: planten en fotosynthese", "Je legt uit wat bladgroenkorrels doen."),
    ("Les 7: voeding en vertering", "Je volgt het voedsel door het verteringsstelsel."),
    ("Les 8: ademhaling", "Je legt uit hoe zuurstof in je bloed komt."),
    ("Les 9: bloedsomloop", "Je beschrijft de weg van het bloed door het lichaam."),
    ("Les 10: herhaling en oefentoets", "Je oefent met de stof van les 1 tot en met 9."),
]
BIO_READING = (
    "Alle levende wezens zijn opgebouwd uit cellen. Een plantencel heeft een celwand en bladgroenkorrels, "
    "een dierlijke cel niet.\n\n"
    "Je kijkt vandaag eerst naar een filmpje over de microscoop. Daarna maak je een korte quiz en lees je de "
    "opdracht voor het practicum."
)
# The three cards LqStore draws: (title, subject, level line, level codes, licence, author, description).
STORE_PACKAGES = [
    ("Betoog schrijven, havo 4", "Nederlandse taal", "havo", ["havo"], "CC-BY-SA-4.0", "Sectie Nederlands, OSG De Vaart",
     "Zes lessen over het betoog: een stelling kiezen, argumenten ordenen en een tegenargument weerleggen."),
    ("Betogen en beschouwen", "Nederlandse taal", "vwo", ["vwo"], "CC-BY-4.0", "Lyceum Noorderhaven",
     "Acht lessen over betogende en beschouwende teksten, met schrijfopdrachten en een rubric."),
    ("Argumenteren in de onderbouw", "Nederlandse taal", "havo/vwo", ["havo", "vwo"], "CC0", "Sectie Nederlands, Zuiddrecht College",
     "Vier lessen over mening, argument en bron, voor leerjaar 2 en 3."),
]


def add_lesson_and_store_boards(b: Builder, courses: dict) -> None:
    """The records LqLearnerFollowLesson, LqLearnerToday, LqLearnerTimetable and LqStore draw
    (identity.conduction.nl/screens): the course Biologie leerjaar 3 havo/vwo
    with ten lessons, the third one with a reading text, a video, a quiz and an
    assignment; Fenna's Wednesday 7 October with Frans cancelled in the 6th
    hour and the mentor hour in another room in the 7th; and three courses
    shared through the course store. Runs last and draws no random number, so
    no earlier uuid moves; the only earlier values it edits are the 3HV-B
    Wednesday's Biologie lesson, which points at lesson 3, and the class's
    teacher list.

    @spec openspec/changes/vo-lesson-store-and-wednesday-records/specs/example-sets/spec.md
    """
    h4b = next(c for c in b.buckets["cohort"] if c["name"] == "3HV-B")
    profiles = {p["ncUserId"]: p for p in b.buckets["learner-profile"]}
    rooms = {r["code"]: r for r in b.buckets["room"]}
    teacher = TEACHER_BY_ID[SUBJECT_TEACHER["BI"][1]]

    # --- the course, its enrolments and its ten lessons ---------------------------------------------------------
    course = b.add("course", {
        "code": "BI-3HV-2026", "name": "Biologie leerjaar 3 havo/vwo", "name_nl": "Biologie leerjaar 3 havo/vwo",
        "description": "Cellen, organen en het menselijk lichaam, in tien lessen voor leerjaar 3 havo/vwo.",
        "level": "vo", "language": "nl", "tags": ["voortgezet onderwijs", "biologie"], "subject": "Biologie",
        "author": teacher[1], "lessonCount": len(BIO_LESSONS), "isPublished": True, "lifecycle": "published",
    })
    # The course's own group, so an enrolment's course stays its group's course. Without an inschrijvingDate its
    # enrolments never count as a pupil's newest (LearnerGroupLabel), so the pupils stay in 3HV-B.
    group = b.add("cohort", {
        "name": course["name"], "programmeId": h4b["programmeId"], "courseId": course["uuid"],
        "teacherIds": [teacher[0]], "learnerIds": list(h4b["learnerIds"]), "period": "Schooljaar",
        "academicYear": STORY_YEAR, "lifecycle": "active", "locationId": h4b["locationId"],
        "teacherAssignments": [{"teacherId": teacher[0], "role": "primary", "days": list(WEEKDAYS)}],
        "kind": "teaching", "programmeYear": 3,
    })
    for nc in h4b["learnerIds"]:
        b.add("enrolment", {
            "learnerId": nc, "learnerRef": profiles[nc]["uuid"], "courseId": course["uuid"], "source": "system",
            "cohortId": group["uuid"], "cohortName": group["name"], "lifecycle": "active",
        })
    lessons = []
    for order, (name, objective) in enumerate(BIO_LESSONS, start=1):
        lessons.append(b.add("lesson", {
            "courseId": course["uuid"], "name": name, "order": order, "contentType": "text", "durationMinutes": 50,
            "learningObjectives": [objective], "author": teacher[1], "subject": "Biologie",
            "blocks": [{"blockId": f"bi3-les{order}-lezen", "type": "richText", "order": 1, "text": objective}],
            "lifecycle": "published",
        }))
    for current, following in zip(lessons, lessons[1:]):
        current["defaultNextLessonId"] = following["uuid"]
    # The import writes rows in file order and LessonNextStepGuard refuses a lesson whose next step it cannot
    # find yet, so the chain is written last lesson first; a first-to-last chain lost nine of ten lessons on a
    # fresh load. Only the bucket's order changes: every uuid stays.
    chain = {lesson["uuid"] for lesson in lessons}
    others = [row for row in b.buckets["lesson"] if row["uuid"] not in chain]
    b.buckets["lesson"][:] = others + list(reversed(lessons))

    # --- lesson 3: reading, video, quiz and assignment -----------------------------------------------------------
    lesson = lessons[2]
    video = b.add("material", {
        "title": "Zo stel je een microscoop scherp", "kind": "video",
        "fileRef": "Biologie/Leerjaar 3/microscoop-scherpstellen.mp4",
        "url": "https://media.zuiddrecht-college.example/biologie/microscoop-scherpstellen.mp4",
        "license": "CC-BY-4.0", "lomTags": ["biologie", "microscoop"], "order": 1, "lessonId": lesson["uuid"],
    })
    quiz = b.add("exam", {
        "title": "Oefenquiz cellen", "description": "8 vragen, telt niet mee voor je cijfer",
        "courseId": course["uuid"], "cohortId": None, "curriculumPlanComponentId": None,
        "itemSelectionMode": "fixed", "scoringScheme": "points", "maxAttempts": 3, "keepScore": "best",
        "availableFrom": stamp(WEDNESDAY, 8, 30), "availableUntil": stamp(dt.date(2026, 10, 16), 17, 0),
        "lifecycle": "published",
    })
    report = b.add("assignment", {
        "title": "Practicumverslag cellen",
        "instructions": "Teken een plantencel en een dierlijke cel zoals je ze onder de microscoop ziet, en benoem de delen.",
        "courseId": course["uuid"], "sessionId": None, "cohortId": h4b["uuid"], "curriculumPlanComponentId": None,
        "dueAt": stamp(dt.date(2026, 10, 16), 17, 0), "maxPoints": 10, "allowLateSubmission": True,
        "lifecycle": "published",
        # What AssignmentLearnerRefsStamp writes on a live save: the group's pupils.
        "learnerRefs": [profiles[nc]["uuid"] for nc in h4b["learnerIds"]],
    })
    lesson["blocks"] = [
        {"blockId": "bi3-les3-lezen", "type": "richText", "order": 1, "text": BIO_READING},
        {"blockId": "bi3-les3-video", "type": "media", "order": 2, "materialId": video["uuid"]},
        {"blockId": "bi3-les3-quiz", "type": "quiz", "order": 3, "assessmentId": quiz["uuid"]},
        {"blockId": "bi3-les3-opdracht", "type": "assignment", "order": 4, "assignmentId": report["uuid"]},
    ]

    # --- Wednesday 7 October: lesson 3 in the 3rd hour, Frans cancelled, the mentor hour moved -------------------
    wednesday = [s for s in b.buckets["session"] if s["cohortId"] == h4b["uuid"] and s["startsAt"].startswith(WEDNESDAY.isoformat())]
    biologie = next(s for s in wednesday if s["courseId"] == courses["BI"]["uuid"])
    biologie["lessonId"] = lesson["uuid"]
    monday_change = next(s for s in b.buckets["session"] if s["cohortId"] == h4b["uuid"] and s["lifecycle"] == "cancelled")
    affected = {"affectedLearnerIds": list(monday_change["affectedLearnerIds"]),
                "affectedParentIds": list(monday_change["affectedParentIds"])}
    for hour, s, code, change in [
        (6, "FA", "1.05", {"lifecycle": "cancelled", "changeReasonKind": "teacher-absence", "changeReason": "De docent is afwezig."}),
        (7, None, "0.10", {"lifecycle": "scheduled", "changeReasonKind": "room-unavailable",
                           "changeReason": "Lokaal 1.12 is vandaag niet beschikbaar; het mentoruur is in lokaal 0.10."}),
    ]:
        (sh, sm), (eh, em) = BELL[hour - 1]
        b.add("session", {
            "cohortId": h4b["uuid"], "courseId": courses[s]["uuid"] if s else None,
            "title": SUBJECTS[s][0] if s else "Mentoruur",
            "startsAt": stamp(WEDNESDAY, sh, sm), "endsAt": stamp(WEDNESDAY, eh, em),
            "location": rooms[code]["name"], "roomId": rooms[code]["uuid"], "lessonHour": hour, **change, **affected,
        })
    for s in ("BI", "FA"):
        b.add("subjectteacherassignment", {"cohortId": h4b["uuid"], "courseId": courses[s]["uuid"], "teacherId": SUBJECT_TEACHER[s][1]})
        if SUBJECT_TEACHER[s][1] not in h4b["teacherIds"]:
            h4b["teacherIds"].append(SUBJECT_TEACHER[s][1])

    # --- the course store: three shared courses, read through the `local` registry -------------------------------
    for title, subject, level, levels, licence, author, description in STORE_PACKAGES:
        lesson_names = [f"Les {n}" for n in range(1, 5)]
        sharing = {"title": title, "description": description, "subject": subject, "educationalLevels": levels,
                   "language": "nl", "license": licence, "author": author, "lessonCount": len(lesson_names),
                   "sharedAt": stamp(dt.date(2026, 9, 14), 10, 0)}
        b.add("shared-course-package", {
            "slug": f"{SET}-course-package-" + "-".join("".join(ch for ch in w if ch.isalnum()) for w in title.lower().split()),
            "kind": "course-package", "title": title, "description": description, "subject": subject,
            "level": level, "levels": levels, "goals": "", "goalsCovered": [], "language": "nl", "license": licence,
            "author": author, "cardLine": f"{subject} · {level} · {licence}", "version": "1", "lessonCount": len(lesson_names),
            "sharedAt": sharing["sharedAt"],
            "package": {
                "schemaVersion": "1.0", "sharing": sharing,
                "course": {"name": title, "code": None, "level": "vo", "language": "nl", "description": description},
                "childCourses": [],
                "lessons": [{"name": n, "order": i, "contentType": "text", "blocks": []} for i, n in enumerate(lesson_names, start=1)],
                "materials": [], "assessments": [], "rubrics": [], "ltiPlacements": [],
            },
        })


# (item title, interaction type, max score, difficulty or None, lifecycle) of the first items LqItemBank draws.
NE_ITEMS = [
    ("Hoofdgedachte tekst Schermtijd", "choice", 1, 0.42, "published"),
    ("Signaalwoorden herkennen", "textEntry", 2, 0.61, "published"),
    ("Betoog: geef je mening", "extendedText", 6, None, "published"),
    ("Zinsdelen in volgorde", "order", 2, 0.38, "draft"),
]
# The rest of the bank's 48 items: a topic per block of eleven, numbered.
NE_ITEM_TOPICS = ["Woordenschat", "Spelling", "Tekstverbanden", "Leesstrategie"]



# Leave requests that wait for the directeur or teamleider (leave-requests-decided-by-the-school): (class,
# skip ncUserIds, kind, first day, last day, reason, school days, decide by). The school days and the deadline are
# what LeaveRequestSchoolDaysStamp writes on a live save; the families are the set's own, standing in for the
# board's El Idrissi and Jansen.
LEAVE_REQUESTS = [
    ("4H1", set(), "religious-observance", "2026-11-19", "2026-11-19", "Religieuze feestdag in de familie.", 1, "2026-10-12"),
    ("5V1", set(), "family-circumstance", "2026-11-26", "2026-11-27", "Begrafenis van een oudoom in Groningen.", 2, "2026-10-13"),
]


# Toetsweek 1 of 4 havo as the vaartveld Editor board's "Toetsrooster" block draws it (portal-public-index T7): the
# school marked the week public, so the website shows day, time, subject and room. (subject, start, end, room name)
PUBLIC_TEST_WEEK = [
    ("NE", "2026-11-09T08:30:00+01:00", "2026-11-09T10:10:00+01:00", "Aula"),
    ("WA", "2026-11-10T08:30:00+01:00", "2026-11-10T10:10:00+01:00", "Lokaal H1.03 (4H1)"),
    ("EN", "2026-11-11T10:30:00+01:00", "2026-11-11T12:10:00+01:00", "Aula"),
    ("GS", "2026-11-12T08:30:00+01:00", "2026-11-12T10:00:00+01:00", "Lokaal H1.03 (4H1)"),
]


TEST_WEEK_PUPIL_NOTE = "Kijk goed welke toetsen meetellen voor je schoolexamen."


def add_public_test_week(b: Builder, courses: dict) -> None:
    """Toetsweek 1 (9 to 13 November 2026), marked public, with the four 4 havo sittings of the vaartveld Editor
    board (portal-public-index). Runs last and draws no random number, so no earlier uuid or value moves."""
    by_name = {c["name"]: c for c in b.buckets["cohort"]}
    rooms = {r["name"]: r for r in b.buckets["room"]}
    h4 = by_name["4H1"]
    # Fenna's 3HV-B sits it too (the calendar's "Toetsweek 1, bovenbouw"); the four public sittings stay 4H1's.
    # Published on 30 September with the message board vaartveld/Berichten draws: written here as
    # ExamPeriodNoticeHandler writes it at publish, because a load fires no transition.
    period = b.add("exam-period", {
        "name": "Toetsweek 1", "startsOn": "2026-11-09", "endsOn": "2026-11-13",
        "cohortIds": [h4["uuid"], by_name["3HV-B"]["uuid"]], "courseIds": [courses[s]["uuid"] for s, *_ in PUBLIC_TEST_WEEK],
        "lifecycle": "published", "public": True,
        "bringList": "Je schoolpas, pennen en potlood, een geodriehoek en je grafische rekenmachine.",
        "pupilNote": TEST_WEEK_PUPIL_NOTE, "senderLine": "Meneer Smit, teamleider bovenbouw",
        "noticeSubject": "Toetsweek 1: je rooster staat klaar",
        "noticeText": "De toetsweek is van 9 tot en met 13 november. " + TEST_WEEK_PUPIL_NOTE,
        "noticeAt": "2026-09-30T12:05:00+02:00", "pupilNotice": True,
    })
    for s, starts, ends, room in PUBLIC_TEST_WEEK:
        name = courses[s]["name"]
        minutes = (dt.datetime.fromisoformat(ends) - dt.datetime.fromisoformat(starts)).seconds // 60
        exam = b.add("exam", {
            "title": f"Toetsweek 1: {name.lower()}, 4H1", "description": f"Schriftelijke toets, {minutes} minuten.",
            "courseId": courses[s]["uuid"], "cohortId": h4["uuid"], "curriculumPlanComponentId": "tw1",
            "gradeEntryComponentId": "tw1", "scoringScheme": "points", "timeLimitMinutes": minutes, "maxAttempts": 1,
            "availableFrom": starts, "availableUntil": ends, "lifecycle": "published",
        })
        b.add("exam-sitting", {
            "examPeriodId": period["uuid"], "assessmentId": exam["uuid"], "cohortIds": [h4["uuid"]],
            "startsAt": starts, "endsAt": ends, "roomIds": [rooms[room]["uuid"]],
            "headcount": len(h4.get("learnerIds") or []), "invigilatorsNeeded": 2, "clashWarnings": [],
            "lifecycle": "planned",
        })


def add_leave_requests(b: Builder, rows: list[tuple]) -> None:
    """An open leave request per row, asked by the pupil's first guardian, for the first pupil of the class on
    its list that the row does not skip. Runs last and draws no random number, so no earlier uuid moves.

    @spec openspec/changes/archive/2026-11-24-leave-requests-decided-by-the-school/tasks.md
    """
    profiles = {p["ncUserId"]: p for p in b.buckets["learner-profile"]}
    for class_name, skip, kind, first, last, reason, school_days, decide_by in rows:
        cohort = next(c for c in b.buckets["cohort"] if c["name"] == class_name)
        pupil = next(profiles[nc] for nc in sorted(cohort["learnerIds"]) if nc not in skip and profiles[nc].get("guardianRefs"))
        b.add("leave-request", {
            "learnerRef": pupil["uuid"], "requestedByRef": pupil["guardianRefs"][0],
            "dateFrom": first, "dateTo": last, "kind": kind, "reason": reason,
            "schoolDays": school_days, "decideBy": decide_by, "lifecycle": "submitted",
            "teacherIds": list(cohort.get("teacherIds") or []),
        })


def add_guardian_and_item_bank_boards(b: Builder) -> None:
    """The records the guardian boards (LqParentTimetable, LqParentMyLearning, LqParentChooseSubjects, LqParentLearningFile),
    LqLearnerCertificate, LqPeerReview, LqItemBank and LqItemAnalysis draw (identity.conduction.nl/screens): a second
    child for Marieke de Jong, so "Voor welk kind" has a choice; Fenna's Certificaat rekenen 2F; Fenna's peer
    review of a classmate's betoog; and the item bank Nederlands onderbouw with 48 items, readable by every
    teacher. Runs last and draws no random number, so no earlier uuid moves; the only earlier value it edits is
    the 1A class list.

    @spec openspec/specs/example-sets/spec.md
    """
    profiles = {p["ncUserId"]: p for p in b.buckets["learner-profile"]}
    fenna = profiles["vo-leerling-121"]
    first_year = next(c for c in b.buckets["cohort"] if c["name"] == "1A")
    classmate = profiles[first_year["learnerIds"][0]]

    # --- a second child for Marieke and Erik de Jong, in the brugklas ------------------------------------------
    number = max(int(nc.rsplit("-", 1)[1]) for nc in profiles if nc.startswith("vo-leerling-")) + 1
    sibling = b.add("learner-profile", {
        "ncUserId": f"vo-leerling-{number:03d}", "givenName": "Mila", "familyName": "de Jong", "birthDate": "2014-02-19",
        "schoolId": fenna["schoolId"], "roles": ["learner"], "parentIds": list(fenna["parentIds"]),
        "guardianRefs": list(fenna["guardianRefs"]), "address": dict(fenna["address"]),
        "emergencyContacts": [dict(c) for c in fenna["emergencyContacts"]], "allergies": None, "medicalConditions": None,
        "beeldmateriaalConsent": dict(fenna["beeldmateriaalConsent"]), "lifecycle": "active",
        "groupLabel": classmate.get("groupLabel"),
    })
    first_year["learnerIds"].append(sibling["ncUserId"])
    for enrolment in [e for e in b.buckets["enrolment"] if e["learnerId"] == classmate["ncUserId"]]:
        b.add("enrolment", {
            **{k: v for k, v in enrolment.items() if k not in ("@self", "uuid", "slug", "learnerId", "learnerRef")},
            "learnerId": sibling["ncUserId"], "learnerRef": sibling["uuid"],
            # She starts in the brugklas with the story year, so the report cards of 2025-2026 are not hers.
            "inschrijvingDate": "2026-08-17",
        })

    # --- Fenna's certificate --------------------------------------------------------------------------------------
    b.add("credential", {
        "learnerId": fenna["uuid"], "learnerUserId": fenna["ncUserId"], "kind": "certificate",
        "issuedAt": stamp(dt.date(2026, 6, 12), 11, 2), "issuerDid": "did:web:zuiddrecht-college.example",
        "signature": "eyJhbGciOiJSUzI1NiJ9.ZGVtby1yZWtlbmVuLTJm.demo-signature-not-verifiable",
        "openbadges3Payload": {
            "@context": ["https://www.w3.org/ns/credentials/v2", "https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json"],
            "type": ["VerifiableCredential", "OpenBadgeCredential"], "name": "Certificaat rekenen 2F",
            "credentialSubject": {"achievement": {
                "name": "Certificaat rekenen 2F",
                "description": "Getallen, verhoudingen, meten en meetkunde en verbanden op referentieniveau 2F.",
            }},
        },
        "issuedBy": SUBJECT_TEACHER["WI"][0], "source": "manual",
        "verificationUrl": "https://zuiddrecht-college.example/c/7KQ2-M9XD", "lifecycle": "issued",
    })

    # --- Fenna reviews a classmate's betoog -----------------------------------------------------------------------
    betoog = next(a for a in b.buckets["assignment"] if a["title"] == "Betoog schrijven")
    work = next(s for s in b.buckets["submission"]
                if s["assignmentId"] == betoog["uuid"] and fenna["ncUserId"] not in s["learnerIds"])
    b.add("peer-review", {
        "assignmentId": betoog["uuid"], "submissionId": work["uuid"], "reviewerId": fenna["ncUserId"],
        "rubricScores": [], "comments": "", "lifecycle": "assigned",
    })

    # --- the item bank Nederlands onderbouw, 48 items -------------------------------------------------------------
    bank = b.add("item-bank", {
        "name": "Nederlands onderbouw", "subject": "Nederlands",
        "description": "Leesvaardigheid, schrijven en woordenschat voor leerjaar 1 tot en met 3.",
        "itemIds": [], "lifecycle": "published",
    })
    rows = list(NE_ITEMS)
    for i in range(48 - len(NE_ITEMS)):
        topic = NE_ITEM_TOPICS[i // 11]
        rows.append((f"{topic} {i % 11 + 1}", "choice", 1, round(0.35 + (i * 7 % 50) / 100, 2), "published"))
    for title, kind, score, difficulty, lifecycle in rows:
        code = "".join(ch if ch.isalnum() else "-" for ch in title.lower()).strip("-")
        item = b.add("item", {
            "itemBankId": bank["uuid"], "title": title, "interactionType": kind,
            "qtiBody": (f'<assessmentItem xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1" identifier="{code}" '
                        f'title="{title}" adaptive="false" timeDependent="false"><itemBody><p>{title}</p></itemBody>'
                        '</assessmentItem>'),
            "maxScore": score, "subjectTags": ["nederlands"], "lifecycle": lifecycle,
            # An item without graded attempts has no difficulty yet ("nog niet berekend").
            **({"difficulty": difficulty} if difficulty is not None else {}),
        })
        bank["itemIds"].append(item["uuid"])


def stamp_group_labels(b: Builder) -> None:
    """Every pupil's group line, as LearnerGroupLabel writes it on a live save
    (school-portals-use-the-new-blocks): the group of the newest active enrolment,
    and " · " with the first teacher's display name when the portal declaration
    names that teacher (lib/Settings/portals/<set>.json accounts; the load command
    gives those accounts that name). Runs last and draws no random number."""
    declaration = os.path.join(ROOT, "lib", "Settings", "portals", f"{SET}.json")
    names = {}
    if os.path.exists(declaration):
        with open(declaration, encoding="utf-8") as handle:
            names = {a["userId"]: a["displayName"] for a in json.load(handle).get("accounts", [])}
    cohorts = {c["uuid"]: c for c in b.buckets.get("cohort", [])}
    newest: dict[str, dict] = {}
    for enrolment in b.buckets.get("enrolment", []):
        ref = enrolment.get("learnerRef")
        if enrolment.get("lifecycle") != "active" or not ref or enrolment.get("cohortId") not in cohorts:
            continue
        if ref not in newest or str(enrolment.get("inschrijvingDate", "")) > str(newest[ref].get("inschrijvingDate", "")):
            newest[ref] = enrolment
    for profile in b.buckets.get("learner-profile", []):
        enrolment = newest.get(profile["uuid"])
        if "learner" not in (profile.get("roles") or []) or enrolment is None:
            continue
        cohort = cohorts[enrolment["cohortId"]]
        teacher = names.get(((cohort.get("teacherIds") or [None])[0]) or "")
        profile["groupLabel"] = cohort["name"] + (" · " + teacher if teacher else "")


def render(data: dict) -> str:
    """Pretty JSON with one compact object per line in each seed bucket (as po.py)."""
    buckets = data["x-openregister"]["seedData"]["objects"]
    data["x-openregister"]["seedData"]["objects"] = "__OBJECTS__"
    text = json.dumps(data, indent=2, ensure_ascii=False)
    parts = []
    for name, rows in buckets.items():
        lines = ",\n".join("          " + json.dumps(row, ensure_ascii=False, separators=(", ", ": ")) for row in rows)
        parts.append(f"        {json.dumps(name)}: [\n{lines}\n        ]")
    return text.replace('"__OBJECTS__"', "{\n" + ",\n".join(parts) + "\n      }") + "\n"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--check", action="store_true", help="exit 1 when the file on disk differs")
    args = parser.parse_args()
    text = render(build())
    if args.check:
        current = open(OUT, encoding="utf-8").read() if os.path.exists(OUT) else ""
        if current != text:
            print(f"{OUT} is out of date; run python3 scripts/example-sets/vo.py", file=sys.stderr)
            return 1
        print(f"{OUT} is up to date")
        return 0
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    with open(OUT, "w", encoding="utf-8") as handle:
        handle.write(text)
    data = json.loads(text)
    counts = {k: len(v) for k, v in data["x-openregister"]["seedData"]["objects"].items()}
    print(f"wrote {OUT}: {data['x-openregister']['profile']['objectCount']} objects")
    for name, n in counts.items():
        print(f"  {name}: {n}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
