#!/usr/bin/env python3
# SPDX-License-Identifier: EUPL-1.2
# Copyright (C) 2026 Conduction B.V.
"""Build lib/Settings/profiles/po.json, the primary school example set.

One fictional school, Basisschool De Wilgenboom in the fictional town of
Zuiddrecht, through one complete school year (2025-2026): two locations, seven
classes for groups 1 to 8 (5 and 6 share a class), about 200 pupils with their
guardians, staff with subject assignments, a school day per class per day with
the absences, late arrivals and early departures a school records, two report
periods with report cards, Cito and doorstroomtoets results, dossier notes,
support requests and a group plan.

WHY A SCRIPT. The set is several thousand objects that must agree with each
other: an absence falls on a school day of the pupil's own class, is marked by
the teacher who works that weekday, and is counted in that pupil's report card.
Hand-editing that is how sets drift. The script is deterministic (fixed seed),
so running it again produces the same file byte for byte, and a reviewer reads
the rules here rather than four megabytes of JSON.

THE CONTRACT. openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md. Every rule is
checked by tests/Unit/Settings/ExampleSetDescriptorContractTest.php; run it
after regenerating.

Usage:
    python3 scripts/example-sets/po.py            write the file
    python3 scripts/example-sets/po.py --check    exit 1 when the file on disk differs

Nothing here is real: no real school, BRIN, person, address or phone number.
Postcodes start with 0 and phone numbers with 06-0, which the Netherlands never
issues; the BRIN 00X1 ends in a digit, which DUO never assigns.
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import os
import random
from decimal import ROUND_HALF_UP, Decimal
import sys
from zoneinfo import ZoneInfo

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
OUT = os.path.join(ROOT, "lib", "Settings", "profiles", "po.json")
AMS = ZoneInfo("Europe/Amsterdam")
TENANT = "00000000-0000-4000-8000-000000000000"
SET = "po"
SET_NUMBER = "01"
YEAR = "2025-2026"
FIRST_DAY = dt.date(2025, 8, 18)
LAST_DAY = dt.date(2026, 7, 10)

# Schema number (the TTTT group of the uuid) per bucket, in load order.
# Parents come before children; removal runs in reverse.
SCHEMAS = [
    "school",
    "vestiging",
    "room",
    "course",
    "curriculum-plan",
    "cohort",
    "staff",
    "learner-profile",
    "enrolment",
    "subjectteacherassignment",
    "report-period",
    # Reserved slot: data-exchange-job left learniq for integriq (data-exchange-to-integriq). The slot keeps
    # every later schema's uuid namespace where it was; the bucket stays empty and is never rendered.
    "data-exchange-job",
    "session",
    "excuse-request",
    "attendance-record",
    "attendance-threshold",
    "attendance-flag",
    "lvs-result",
    "report-card",
    "group-plan",
    "group-plan-subgroup",
    "group-plan-evaluation",
    "support-request",
    "dossier-note",
    # Appended last so every earlier schema keeps its uuid namespace (attendance-summary-per-school-year).
    "attendance-summary",
    # direct-conference-booking: appended, so every earlier schema keeps its uuid namespace.
    "conference-round",
    "teacher-availability",
    "conference-slot",
    # Appended last for the same reason (portal-parent-child-record).
    "school-event",
    "assignment",
    "submission",
    # Appended last (school-portals-use-the-new-blocks): every earlier schema keeps its uuid namespace.
    "report-subject-grade",
    # Appended last (guardian-tasks-per-child-and-self-assessment): every earlier schema keeps its uuid namespace.
    "conference-invitation",
    # Appended last (exset-po-records-for-detail-boards): one record each for the detail pages that had none.
    "programme",
    "admissions-round",
    "admission",
    "credential",
    "item-bank",
    "item",
    "peer-review",
    "lesson",
    # Appended last (permission-slips): every earlier schema keeps its uuid namespace.
    "permission-request",
    "permission-response",
    # Appended last (leave-requests-decided-by-the-school, after permission-slips): every earlier schema keeps its uuid namespace.
    "leave-request",
    # Appended last (today-first-per-school-role): every earlier schema keeps its uuid namespace.
    "learning-plan",
    # Appended last (guardian-reports-and-documents T6): every earlier schema keeps its uuid namespace.
    "school-document",
]

# School events a parent sees in the portal calendar: (title, start, end, kind, groups or None for the whole
# school, description). The first five fall in the set's own year; the rest in the next one, so a parent
# opening the portal in autumn 2026 has something coming (portal-parent-child-record).
SCHOOL_EVENTS = [
    ("Kerstviering", "2025-12-18T17:30:00+01:00", "2025-12-18T19:00:00+01:00", "celebration", None, "Kerstdiner in de klas, daarna samen zingen op het plein."),
    ("Koningsspelen", "2026-04-24", None, "sports-day", None, "Sport en spel op het veld achter de school. Gymkleren aan."),
    ("Schoolreis", "2026-06-05", None, "trip", ["Groep 7"], "Met de bus naar het Openluchtmuseum. Neem een lunchpakket mee."),
    ("Kamp groep 8", "2026-06-24", "2026-06-26", "trip", ["Groep 8"], "Drie dagen op kamp in de bossen."),
    ("Sportdag", "2026-05-29", None, "sports-day", None, "De sportdag voor alle groepen."),
    ("Opening Kinderboekenweek", "2026-09-30T08:30:00+02:00", "2026-09-30T09:15:00+02:00", "event", None, "Op het plein, ouders zijn welkom."),
    ("Schoolfotograaf", "2026-10-07", None, "event", None, "In de ochtend, voor het uitje."),
    ("Excursie Rijksmuseum", "2026-11-12T09:00:00+01:00", "2026-11-12T15:00:00+01:00", "trip", ["Groep 7", "Groep 8"], "Met de trein naar Amsterdam. Begeleiders gezocht."),
    ("Sinterklaasviering", "2026-12-04", None, "celebration", None, "Sinterklaas komt op school. De leerlingen zijn om 12.00 uur vrij."),
    ("Kerstdiner", "2026-12-17T17:30:00+01:00", "2026-12-17T19:00:00+01:00", "celebration", None, "Kerstdiner in de klas."),
]

# Homework per class from group 3: (subject course code, title, due date, instructions). The first is past
# due and handed in by most pupils; the others are open in October 2026.
HOMEWORK = [
    ("PO-REK", "Rekenen: oefenblad breuken", "2026-09-25", "Maak het oefenblad af en lever het in."),
    ("PO-TAAL", "Taal: woordenlijst week 41", "2026-10-09", "Leer de woorden van week 41 voor het dictee."),
    ("PO-REK", "Rekenen: tafels oefenen", "2026-10-16", "Oefen de tafels van 6, 7 en 8 tien minuten per dag."),
]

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
    (dt.date(2025, 11, 14), "Studiedag team"),
    (dt.date(2026, 3, 11), "Studiedag rekenen"),
    (dt.date(2026, 6, 19), "Studiedag afsluiting schooljaar"),
]
PERIODS = [
    ("1", "Rapport 1", FIRST_DAY, dt.date(2026, 1, 30)),
    ("2", "Rapport 2", dt.date(2026, 2, 2), LAST_DAY),
]
WEEKDAYS = ["monday", "tuesday", "wednesday", "thursday", "friday"]
DAG = ["maandag", "dinsdag", "woensdag", "donderdag", "vrijdag", "zaterdag", "zondag"]
MAAND = ["januari", "februari", "maart", "april", "mei", "juni", "juli", "augustus", "september", "oktober", "november", "december"]

BOYS = [
    "Daan", "Sem", "Luuk", "Bram", "Finn", "Milan", "Levi", "Noah", "Jesse", "Thijs", "Mees", "Siem", "Julian", "Ruben",
    "Jayden", "Lars", "Thomas", "Tim", "Stijn", "Gijs", "Adam", "Mohammed", "Yusuf", "Liam", "Olivier", "Hugo", "Otis",
    "Teun", "Boaz", "Jens", "Guus", "Hidde", "Floris", "Vince", "Ravi", "Koen", "Joep", "Sven", "Niek", "Mats",
]
GIRLS = [
    "Emma", "Julia", "Mila", "Tess", "Sophie", "Zoë", "Sara", "Nora", "Yara", "Eva", "Evi", "Liv", "Lotte", "Noor",
    "Saar", "Lieke", "Fleur", "Anna", "Nina", "Maud", "Isa", "Roos", "Fenna", "Lina", "Amira", "Hanna", "Jasmijn",
    "Floor", "Ilse", "Vera", "Femke", "Esmee", "Norah", "Elin", "Luna", "Fay", "Mirthe", "Sanne", "Iris", "Merel",
]
ADULT_M = ["Mark", "Peter", "Jeroen", "Bas", "Martijn", "Erik", "Rick", "Dennis", "Tarik", "Hasan", "Joost", "Wouter", "Sander", "Niels", "Arjen", "Pieter", "Ricardo", "Karim"]
ADULT_F = ["Linda", "Sanne", "Esther", "Marloes", "Anouk", "Kim", "Iris", "Fatima", "Laura", "Nicole", "Petra", "Judith", "Ingrid", "Samira", "Eline", "Mirjam", "Chantal", "Naima"]
SURNAME_HEAD = ["Wilgen", "Berken", "Linden", "Kastanje", "Hazel", "Vlier", "Meidoorn", "Riet", "Heide", "Klaver", "Duin", "Beek", "Veen", "Molen", "Weide", "Esdoorn", "Lijsterbes", "Iepen", "Walnoot", "Hulst"]
SURNAME_TAIL = ["hof", "kamp", "veld", "hout", "laan", "brink", "horst", "dal", "meer", "wijk", "berg", "rode", "stein", "gaard"]
STREETS = ["Wilgenlaan", "Berkenstraat", "Kastanjehof", "Molenweg", "Hazelaarpad", "Vlierbes", "Rietkraag", "Heidestraat", "Klaverweide", "Duinroos", "Beekdal", "Veenpluis", "Esdoornlaan", "Iepenhof"]

# Class, leerjaren, size (split for 5/6), location key, room key.
CLASSES = [
    ("Groep 1", [1], [24], "noorderpark", "lokaal-1"),
    ("Groep 2", [2], [27], "noorderpark", "lokaal-2"),
    ("Groep 3", [3], [29], "noorderpark", "lokaal-3"),
    ("Groep 4", [4], [28], "hoofd", "lokaal-4"),
    ("Groep 5/6", [5, 6], [15, 15], "hoofd", "lokaal-5"),
    ("Groep 7", [7], [30], "hoofd", "lokaal-7"),
    ("Groep 8", [8], [30], "hoofd", "lokaal-8"),
]
# Teachers per class: (ncUserId, role, days). 5/6 keeps the promoted duo split.
TEACHERS = {
    "Groep 1": [("po-leerkracht-01", "primary", WEEKDAYS)],
    "Groep 2": [("po-leerkracht-02", "primary", WEEKDAYS[:3]), ("po-leerkracht-03", "duo-partner", WEEKDAYS[3:])],
    "Groep 3": [("po-leerkracht-04", "primary", WEEKDAYS)],
    "Groep 4": [("po-leerkracht-07", "primary", WEEKDAYS)],
    "Groep 5/6": [("po-leerkracht-05", "primary", WEEKDAYS[:3]), ("po-leerkracht-06", "duo-partner", WEEKDAYS[3:])],
    "Groep 7": [("po-leerkracht-09", "primary", WEEKDAYS)],
    "Groep 8": [("po-leerkracht-10", "primary", WEEKDAYS[:2]), ("po-leerkracht-11", "duo-partner", WEEKDAYS[2:])],
}
GYM_TEACHER = "po-vakleerkracht-01"
IB = "po-ib-01"
REPORT_SUBJECTS = [
    ("PO-REK", "Rekenen", 0.0),
    ("PO-TAAL", "Taal", 0.1),
    ("PO-SPEL", "Spelling", -0.1),
    ("PO-TL", "Technisch lezen", 0.0),
    ("PO-BL", "Begrijpend lezen", -0.2),
    ("PO-WO", "Wereldoriëntatie", 0.3),
]
LVS_INSTRUMENTS = [("Rekenen-Wiskunde", 0.0), ("Begrijpend lezen", -0.1), ("Spelling", 0.05)]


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


def school_days() -> list[dt.date]:
    off = set()
    for _name, start, end in HOLIDAYS:
        d = start
        while d <= end:
            off.add(d)
            d += dt.timedelta(days=1)
    off |= {d for d, _ in STUDY_DAYS}
    days = []
    d = FIRST_DAY
    while d <= LAST_DAY:
        if d.weekday() < 5 and d not in off:
            days.append(d)
        d += dt.timedelta(days=1)
    return days


def minutes_of(day: dt.date) -> int:
    """Wednesday is a short day (08:30 to 12:15), the others run 08:30 to 14:15."""
    return 225 if day.weekday() == 2 else 345


def build() -> dict:
    return SchoolYear().build()


class SchoolYear:
    """One run of the primary school set. The steps run in a fixed order and share one random
    generator, so every draw, and therefore the file, is the same on each run."""

    def __init__(self) -> None:
        self.rng = random.Random(20250818)
        self.b = Builder()
        self.days = school_days()

    def build(self) -> dict:
        self.add_school_and_rooms()
        self.add_courses_and_plans()
        self.add_pupils()
        self.add_classes()
        self.add_staff()
        self.add_enrolments()
        self.add_subject_teachers()
        self.add_report_periods()
        self.add_sessions()
        self.draw_attendance_marks()
        self.mark_unexcused_absences()
        self.add_excuse_requests()
        self.add_attendance_records()
        self.add_attendance_summaries()
        self.add_leerplicht_flag()
        self.add_lvs_results()
        self.add_report_cards()
        self.add_group_plan()
        self.add_care()
        self.add_parent_evenings()
        self.add_portal_records()
        return self.assemble()

    def add_school_and_rooms(self) -> None:
        """The school, its two locations and a room per class."""
        self.school = self.b.add("school", {"brin": "00X1", "name": "Basisschool De Wilgenboom", "pedagogicalConcept": "regular"})
        self.locations = {
            "hoofd": self.b.add("vestiging", {
                "schoolId": self.school["uuid"], "vestigingscode": "00X100", "onderwijslocatiecode": None,
                "name": "Hoofdlocatie", "street": "Wilgenlaan 12", "postalCode": "0421 WD", "city": "Zuiddrecht",
            }),
            "noorderpark": self.b.add("vestiging", {
                "schoolId": self.school["uuid"], "vestigingscode": "00X101", "onderwijslocatiecode": "00X101-A",
                "name": "Dependance Noorderpark", "street": "Noorderpark 12", "postalCode": "0423 NP", "city": "Zuiddrecht",
            }),
        }
        self.rooms = {}
        for name, _lj, _sizes, loc, room in CLASSES:
            self.rooms[room] = self.b.add("room", {
                "name": "Lokaal " + name.lower(), "code": room.upper(), "capacity": 32, "kind": "classroom",
                "facilities": ["digibord"], "buildingCode": self.locations[loc]["vestigingscode"], "floor": "0",
            })
        self.b.add("room", {"name": "Gymzaal", "code": "GYM", "capacity": 35, "kind": "gym", "facilities": ["kleedkamers"],
                            "buildingCode": "00X100", "floor": "0"})

    def course(self, code: str, name: str, description: str) -> dict:
        return self.b.add("course", {"code": code, "name": name, "name_nl": name, "description": description, "level": "po",
                                     "language": "nl", "tags": ["basisonderwijs"], "lifecycle": "published"})

    def add_courses_and_plans(self) -> None:
        """The courses and their curriculum plans."""
        self.basis = self.course("PO-BAS", "Basisonderwijs", "Inschrijving in het basisonderwijs van groep 1 tot en met 8.")
        self.subject_courses = {code: self.course(code, name, "Vak in groep 3 tot en met 8.") for code, name, _o in REPORT_SUBJECTS}
        self.names_by_uuid = {c["uuid"]: c["name"] for c in self.subject_courses.values()}
        self.english = self.course("PO-ENG", "Engels", "Engels in groep 7 en 8.")
        self.gym = self.course("PO-BEW", "Bewegingsonderwijs", "Gymles door de vakleerkracht, twee keer per week.")
        self.plans = {}
        for code, name, _offset in REPORT_SUBJECTS:
            self.plans[code] = self.b.add("curriculum-plan", {
                "name": f"{name} groep 3 tot en met 8, {YEAR}", "kind": "generic", "formula": "weighted-average",
                "requiredCourseIds": [self.subject_courses[code]["uuid"]], "electiveCourseIds": [],
                "passRules": [{"componentId": None, "minValue": 5.5}],
                "periods": [{"periodId": p[0], "label": p[1], "startDate": p[2].isoformat(), "endDate": p[3].isoformat()} for p in PERIODS],
                "lifecycle": "published",
            })

    def add_pupils(self) -> None:
        """The pupils per class, their families and guardians."""
        self.pupils = []
        for name, leerjaren, sizes, _loc, _room in CLASSES:
            for leerjaar, size in zip(leerjaren, sizes):
                for _ in range(size):
                    boy = self.rng.random() < 0.5
                    # Born in the school year that makes them `leerjaar + 3` on 1 October 2025.
                    start = dt.date(2025 - (leerjaar + 4), 10, 1)
                    birth = start + dt.timedelta(days=self.rng.randrange(365))
                    self.pupils.append({"class": name, "leerjaar": leerjaar, "boy": boy,
                                        "given": self.rng.choice(BOYS if boy else GIRLS), "birth": birth,
                                        "ability": self.rng.gauss(0, 1), "punctual": self.rng.random()})
        self.add_families(self.group_families())
        # Guardians are all added above; pupils follow in class order.
        self.pupils.sort(key=lambda p: (CLASSES.index(next(c for c in CLASSES if c[0] == p["class"])), p["leerjaar"], p["surname"], p["given"]))
        for n, p in enumerate(self.pupils, start=1):
            self.add_pupil_profile(n, p)

    def group_families(self) -> list[list[dict]]:
        """Families: siblings sit in different leerjaren."""
        by_leerjaar: dict[int, list[dict]] = {}
        for p in self.pupils:
            by_leerjaar.setdefault(p["leerjaar"], []).append(p)
        for pool in by_leerjaar.values():
            self.rng.shuffle(pool)
        families = []
        while any(by_leerjaar.values()):
            size = self.rng.choices([1, 2, 3], weights=[62, 32, 6])[0]
            open_years = [lj for lj, pool in by_leerjaar.items() if pool]
            chosen = self.rng.sample(open_years, min(size, len(open_years)))
            families.append([by_leerjaar[lj].pop() for lj in chosen])
        return families

    def add_families(self, families: list[list[dict]]) -> None:
        """A surname, an address and one or two guardians per family, copied onto its children."""
        guardian_counter = 0
        used_names = set()
        for index, kids in enumerate(families):
            while True:
                surname = self.rng.choice(SURNAME_HEAD) + self.rng.choice(SURNAME_TAIL)
                if surname not in used_names or len(used_names) > 250:
                    used_names.add(surname)
                    break
            address = {"street": self.rng.choice(STREETS), "houseNumber": str(self.rng.randint(1, 140)),
                       "postalCode": f"04{self.rng.randint(10, 39)} {self.rng.choice('ABDEGHKLMNPRSTWZ')}{self.rng.choice('ABDEGHKLMNPRSTWZ')}",
                       "city": "Zuiddrecht", "country": "NL"}
            single = self.rng.random() < 0.15
            guardians = []
            for g in range(1 if single else 2):
                guardian_counter += 1
                female = (g == 0) if not single else self.rng.random() < 0.75
                guardians.append(self.b.add("learner-profile", {
                    "ncUserId": f"po-ouder-{guardian_counter:03d}",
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

    def add_pupil_profile(self, n: int, p: dict) -> None:
        """The pupil's account id, enrolment date and learner profile."""
        p["nc"] = f"po-leerling-{n:03d}"
        # Enrolled on the fourth birthday, or on the first school day of the year for anyone older.
        fourth = dt.date(p["birth"].year + 4, p["birth"].month, min(p["birth"].day, 28))
        while fourth.weekday() >= 5:
            fourth += dt.timedelta(days=1)
        p["enrolled"] = fourth
        emergency = []
        if self.rng.random() < 0.4:
            emergency = [{"name": ("Oma " if self.rng.random() < 0.6 else "Opa ") + p["surname"], "relationship": "grootouder",
                          "phone": f"06-0000{self.rng.randint(1000, 9999)}", "priority": 1}]
        consent = {k: (None if self.rng.random() < 0.08 else self.rng.random() < 0.8) for k in ["website", "socialMedia", "schoolgids", "classPhoto", "video"]}
        p["profile"] = self.b.add("learner-profile", {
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
            "allergies": (["pinda's"] if self.rng.random() < 0.05 else None),
            "medicalConditions": (["astma"] if self.rng.random() < 0.03 else None),
            "beeldmateriaalConsent": consent,
            "lifecycle": "active",
        })

    def add_classes(self) -> None:
        """A cohort per class."""
        self.cohorts = {}
        for name, _lj, _sizes, loc, room in CLASSES:
            teachers = TEACHERS[name]
            notes = None
            if name == "Groep 5/6":
                notes = "Combinatiegroep met een duo: de eerste leerkracht op maandag tot en met woensdag, de tweede op donderdag en vrijdag."
            if name == "Groep 7":
                notes = "Extra aandacht voor rekenen dit jaar; twee keer per week verlengde instructie."
            self.cohorts[name] = self.b.add("cohort", {
                "name": name, "period": "Schooljaar", "academicYear": YEAR, "courseId": self.basis["uuid"],
                "teacherIds": [t[0] for t in teachers],
                "learnerIds": [p["nc"] for p in self.pupils if p["class"] == name],
                "lifecycle": "active", "locationId": self.locations[loc]["uuid"],
                "teacherAssignments": [{"teacherId": t[0], "role": t[1], "days": t[2]} for t in teachers],
                "notes": notes, "kind": "teaching",
            })
            self.cohorts[name]["_room"] = self.rooms[room]["uuid"]

    def add_staff(self) -> None:
        """The teachers and the other staff."""
        staff_rows = [("po-directeur-01", ["administrator"], ["schoolleider"], WEEKDAYS),
                      (IB, ["coordinator"], ["intern begeleider", "bevoegdheid groep 1-8"], ["monday", "tuesday", "thursday"])]
        for name, *_rest in CLASSES:
            for teacher, _role, work in TEACHERS[name]:
                qual = ["bevoegdheid groep 1-8"]
                if name in ("Groep 1", "Groep 2"):
                    qual.append("jonge kind specialist")
                if name == "Groep 5/6":
                    qual = ["bevoegdheid groep 5-8"]
                staff_rows.append((teacher, ["teacher", "mentor"], qual, work))
        staff_rows += [(GYM_TEACHER, ["teacher"], ["vakbekwaamheid bewegingsonderwijs"], ["tuesday", "thursday"]),
                       ("po-onderwijsassistent-01", ["teaching-assistant"], ["onderwijsassistent"], ["monday", "tuesday", "thursday", "friday"]),
                       ("po-administratie-01", ["administrator"], ["BHV"], ["monday", "wednesday", "friday"])]
        for nc, roles, qual, work in staff_rows:
            self.b.add("staff", {"ncUserId": nc, "roles": roles, "qualifications": qual, "workingDays": work})

    def add_enrolments(self) -> None:
        """Every pupil enrolled in their class."""
        by_date = sorted(self.pupils, key=lambda p: (p["enrolled"], p["nc"]))
        for volgnummer, p in enumerate(by_date, start=1):
            p["volgnummer"] = volgnummer
        for p in self.pupils:
            cohort = self.cohorts[p["class"]]
            self.b.add("enrolment", {
                "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "courseId": self.basis["uuid"], "source": "admission",
                "cohortId": cohort["uuid"], "lifecycle": "active", "inschrijvingDate": p["enrolled"].isoformat(),
                # The readable copy ReadableCopyStamp writes on a live save (site-guardian-portal-design).
                "cohortName": cohort["name"],
                "volgnummer": p["volgnummer"], "locationId": cohort["locationId"], "leerjaar": p["leerjaar"],
            })

    def add_subject_teachers(self) -> None:
        """The subject teachers per class."""
        for name, leerjaren, *_rest in CLASSES:
            cohort = self.cohorts[name]
            teachers = TEACHERS[name]
            first, second = teachers[0][0], teachers[-1][0]
            if max(leerjaren) >= 3:
                self.b.add("subjectteacherassignment", {"cohortId": cohort["uuid"], "courseId": self.subject_courses["PO-REK"]["uuid"], "teacherId": first})
                self.b.add("subjectteacherassignment", {"cohortId": cohort["uuid"], "courseId": self.subject_courses["PO-TAAL"]["uuid"], "teacherId": second})
            if max(leerjaren) >= 7:
                self.b.add("subjectteacherassignment", {"cohortId": cohort["uuid"], "courseId": self.english["uuid"], "teacherId": second})
            self.b.add("subjectteacherassignment", {"cohortId": cohort["uuid"], "courseId": self.gym["uuid"], "teacherId": GYM_TEACHER})

    def add_report_periods(self) -> None:
        """The two report periods."""
        self.periods = []
        for code, label, start, end in PERIODS:
            self.periods.append(self.b.add("report-period", {
                "name": label, "academicYear": YEAR, "periodCode": code, "startDate": start.isoformat(), "endDate": end.isoformat(),
                "curriculumPlanIds": [plan["uuid"] for plan in self.plans.values()],
                "cohortIds": [c["uuid"] for c in self.cohorts.values()],
                "lockDate": stamp(end + dt.timedelta(days=7), 17, 0), "attendanceIncluded": True, "lifecycle": "composed",
                "holidays": [{"name": h[0], "startDate": h[1].isoformat(), "endDate": h[2].isoformat()} for h in HOLIDAYS if start <= h[1] <= end],
                "studyDays": [{"date": s[0].isoformat(), "description": s[1]} for s in STUDY_DAYS if start <= s[0] <= end],
                "schoolId": self.school["uuid"],
            }))

    def teacher_on(self, name: str, day: dt.date) -> str:
        weekday = WEEKDAYS[day.weekday()]
        return next(t[0] for t in TEACHERS[name] if weekday in t[2])

    def add_sessions(self) -> None:
        """A school day per class per day."""
        self.sessions: dict[tuple[str, dt.date], dict] = {}
        for name, *_rest in CLASSES:
            cohort = self.cohorts[name]
            for day in self.days:
                end_h, end_m = (12, 15) if day.weekday() == 2 else (14, 15)
                self.sessions[(name, day)] = self.b.add("session", {
                    "cohortId": cohort["uuid"], "courseId": self.basis["uuid"],
                    "title": f"{name}, {DAG[day.weekday()]} {day.day} {MAAND[day.month - 1]} {day.year}",
                    "startsAt": stamp(day, 8, 30), "endsAt": stamp(day, end_h, end_m),
                    "location": "Lokaal " + name.lower(), "roomId": cohort["_room"],
                    "lifecycle": "completed",
                })

    def draw_attendance_marks(self) -> None:
        """Marks per pupil: illness spells (excused), appointments (left early),
        late arrivals, and a handful of unexcused absences."""
        self.marks: dict[str, dict[dt.date, tuple[str, str, int | None]]] = {}
        for p in self.pupils:
            own = [d for d in self.days if d >= p["enrolled"]]
            if own:
                self.marks[p["nc"]] = self.pupil_marks(p, own)

    def pupil_marks(self, p: dict, own: list[dt.date]) -> dict[dt.date, tuple[str, str, int | None]]:
        """One pupil's illness spells, appointments and late arrivals over the school days they were enrolled."""
        pupil_marks: dict[dt.date, tuple[str, str, int | None]] = {}
        for _ in range(min(6, max(0, int(self.rng.gauss(2.2, 1.3))))):
            winter = [d for d in own if d.month in (11, 12, 1, 2, 3)]
            start = self.rng.choice(winter if winter and self.rng.random() < 0.65 else own)
            length = self.rng.choices([1, 2, 3, 4, 5], weights=[30, 30, 20, 12, 8])[0]
            i = own.index(start)
            for d in own[i:i + length]:
                pupil_marks[d] = ("absent-excused", "Ziek gemeld door ouder", 0)
        for _ in range(self.rng.choices([0, 1, 2], weights=[55, 35, 10])[0]):
            d = self.rng.choice(own)
            if d not in pupil_marks:
                pupil_marks[d] = ("left-early", self.rng.choice(["Tandarts", "Huisarts", "Orthodontist"]), minutes_of(d) - 90)
        lates = self.rng.choices([0, 1, 2, 4, 9], weights=[40, 30, 15, 10, 5])[0] if p["punctual"] < 0.9 else 0
        for _ in range(lates):
            d = self.rng.choice(own)
            if d not in pupil_marks:
                late_by = self.rng.choice([5, 10, 15, 20])
                pupil_marks[d] = ("late", "Te laat binnengekomen", minutes_of(d) - late_by)
        return pupil_marks

    def mark_unexcused_absences(self) -> None:
        """The refused extra leave and the leerplicht case, marked as unexcused absences."""
        # Extra leave refused before the May holiday: two families take it anyway.
        refused = [p for p in self.pupils if p["class"] in ("Groep 4", "Groep 7")][:3]
        for p in refused:
            for d in (dt.date(2026, 4, 23), dt.date(2026, 4, 24)):
                self.marks[p["nc"]][d] = ("absent-unexcused", "Extra verlof niet toegekend, toch afwezig", 0)

        # The leerplicht case: a pupil in groep 7 misses most of three weeks in March.
        self.signal = next(p for p in self.pupils if p["class"] == "Groep 7" and p["enrolled"] <= FIRST_DAY and p["nc"] not in {r["nc"] for r in refused})
        self.signal_days = [d for d in self.days if dt.date(2026, 3, 2) <= d <= dt.date(2026, 3, 20) and d.weekday() != 2][:7]
        for d in self.signal_days:
            self.marks[self.signal["nc"]][d] = ("absent-unexcused", "Niet ziek gemeld, ouders niet bereikbaar", 0)

    def add_excuse_requests(self) -> None:
        """Guardians report some illness spells through the portal: an excuse request each."""
        self.excuses: dict[tuple[str, dt.date], dict] = {}
        spell_owners = [p for p in self.pupils if any(m[0] == "absent-excused" for m in self.marks.get(p["nc"], {}).values())]
        for p in self.rng.sample(spell_owners, 15):
            run = self.first_illness_spell(p)
            guardian = p["guardians"][0]
            req = self.b.add("excuse-request", {
                "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"],
                "submittedBy": guardian["ncUserId"], "submittedByRef": guardian["uuid"],
                "dateFrom": run[0].isoformat(), "dateTo": run[-1].isoformat(),
                "reason": self.rng.choice(["Griep", "Koorts", "Buikgriep", "Waterpokken"]), "reasonKind": "illness",
                "submittedAuthLevel": "basic", "decidedBy": self.teacher_on(p["class"], run[0]),
                "decidedAt": stamp(run[0], 10, 15), "decisionNote": None, "lifecycle": "approved",
            })
            for d in run:
                self.excuses[(p["nc"], d)] = req

    def first_illness_spell(self, p: dict) -> list[dt.date]:
        """The consecutive school days of a pupil's first excused absence."""
        spell = sorted(d for d, m in self.marks[p["nc"]].items() if m[0] == "absent-excused")
        run = [spell[0]]
        for d in spell[1:]:
            if self.days.index(d) != self.days.index(run[-1]) + 1:
                break
            run.append(d)
        return run

    def add_attendance_records(self) -> None:
        """An attendance record per mark."""
        self.signal_records = []
        for p in self.pupils:
            for d in sorted(self.marks.get(p["nc"], {})):
                status, reason, minutes = self.marks[p["nc"]][d]
                rec = self.b.add("attendance-record", {
                    "sessionId": self.sessions[(p["class"], d)]["uuid"], "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"],
                    "cohortId": self.cohorts[p["class"]]["uuid"], "status": status,
                    "minutesAttended": minutes, "markedBy": self.teacher_on(p["class"], d),
                    "markedAt": stamp(d, 8, 50 if status == "late" else 40), "reason": reason,
                    "excuseRequestId": (self.excuses[(p["nc"], d)]["uuid"] if (p["nc"], d) in self.excuses else None),
                    # The roll-call's fields (attendance-roll-call): minutes late, and why an excused pupil was away.
                    "lateMinutes": (minutes_of(d) - minutes) if status == "late" else None,
                    "absenceReasonKind": "illness" if status == "absent-excused" else None,
                })
                if p is self.signal and status == "absent-unexcused":
                    self.signal_records.append(rec["uuid"])

    def add_attendance_summaries(self) -> None:
        """Attendance summaries (attendance-summary-per-school-year): one row per pupil for the year, counted with
        the rules of AttendanceSummaryCalculator. Every school day has one session, so an absent mark is an absent day."""
        for p in self.pupils:
            pm = self.marks.get(p["nc"], {})
            excused = sum(1 for m in pm.values() if m[0] == "absent-excused")
            unexcused = sum(1 for m in pm.values() if m[0] == "absent-unexcused")
            lates = [d for d, m in pm.items() if m[0] == "late"]
            cohort = self.cohorts[p["class"]]
            self.b.add("attendance-summary", {
                "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "schoolYear": YEAR,
                "absentDays": excused + unexcused, "absentAuthorisedDays": excused, "absentUnauthorisedDays": unexcused,
                "lateCount": len(lates), "lateMinutes": sum(minutes_of(d) - pm[d][2] for d in lates),
                "updatedAt": stamp(LAST_DAY, 18, 0),
                "teacherIds": sorted(set(cohort["teacherIds"]) | {a["teacherId"] for a in cohort["teacherAssignments"]}),
            })

    def add_leerplicht_flag(self) -> None:
        """The leerplicht threshold and the flag the March case raised on it."""
        threshold = self.b.add("attendance-threshold", {
            "name": "Leerplicht: 16 uur ongeoorloofd verzuim in 4 weken", "kind": "leerplicht-16uur", "scope": "per-learner",
            "window": {"type": "rolling-weeks", "weeks": 4, "termId": None}, "metric": "unexcused-lesuren", "limit": 16,
            "lessonHourMinutes": 60,
            # attendance-warns-before-the-threshold: the school warns from a quarter of the limit, so the head
            # of school sees Finn and Ryan (board wilgenboom/LqRoleC) long before a report is due.
            "warnAtHours": PO_WARN_AT_HOURS,
            "onCross": {"notify": True, "notifyRoles": ["mentor", "coordinator"], "createFlag": True, "dataExchangeTarget": None},
            "active": True, "lifecycle": "active",
        })
        self.b.add("attendance-flag", {
            "learnerId": self.signal["nc"], "attendanceThresholdId": threshold["uuid"], "cohortId": self.cohorts["Groep 7"]["uuid"],
            "windowStart": dt.date(2026, 3, 2).isoformat(), "windowEnd": dt.date(2026, 3, 27).isoformat(),
            "metricValue": round(sum(minutes_of(d) for d in self.signal_days) / 60, 2), "breachingRecordIds": self.signal_records,
            "mentorId": TEACHERS["Groep 7"][0][0], "flagKind": "signal-verzuim", "lifecycle": "resolved",
            "interventions": [
                {"recordedBy": IB, "recordedAt": stamp(dt.date(2026, 3, 23), 15, 30),
                 "note": "Gesprek met ouders op school; afspraken gemaakt over ziekmelden en de ochtendroutine."},
            ],
        })

    def level(self, z: float) -> str:
        return "I" if z > 0.84 else "II" if z > 0.25 else "III" if z > -0.25 else "IV" if z > -0.84 else "V"

    def add_lvs_results(self) -> None:
        """The LVS (Cito and doorstroomtoets) results."""
        # The import jobs these results arrived through live in integriq now (data-exchange-to-integriq), so the
        # results carry no dataExchangeJobId.

        for p in self.pupils:
            if p["leerjaar"] < 3 or p["enrolled"] > dt.date(2026, 1, 12):
                continue
            moments = [("M", dt.date(2026, 1, 19))]
            if p["leerjaar"] < 8:
                moments.append(("E", dt.date(2026, 6, 1)))
            for code, base_day in moments:
                for instrument, offset in LVS_INSTRUMENTS:
                    z = max(-2.5, min(2.5, p["ability"] + offset + self.rng.gauss(0, 0.45)))
                    months = (p["leerjaar"] - 3) * 10 + (5 if code == "M" else 10)
                    self.b.add("lvs-result", {
                        "provider": "cito", "instrument": instrument, "moment": f"{code}{p['leerjaar']}",
                        "takenAt": (base_day + dt.timedelta(days=self.rng.randrange(10))).isoformat(),
                        "rawScore": None, "vaardigheidsscore": round(40 + months * 1.6 + z * 9, 1),
                        "niveau": self.level(z), "referentieniveau": None, "dle": round(max(1, months + z * 5)),
                        "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "dataExchangeJobId": None, "lifecycle": "verified",
                    })
            if p["leerjaar"] == 8:
                z = max(-2.5, min(2.5, p["ability"] + self.rng.gauss(0, 0.3)))
                self.b.add("lvs-result", {
                    "provider": "iep", "instrument": "Doorstroomtoets", "moment": "februari 2026",
                    "takenAt": dt.date(2026, 2, 10).isoformat(), "rawScore": None, "vaardigheidsscore": round(80 + z * 7, 1),
                    "niveau": self.level(z), "referentieniveau": ("2F/1S" if z > 0.4 else "1F" if z > -1.2 else "onder 1F"),
                    "dle": None, "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "dataExchangeJobId": None, "lifecycle": "verified",
                })

    def add_report_cards(self) -> None:
        """A report card per pupil per report period."""
        for (code, _label, start, end), period in zip(PERIODS, self.periods):
            for p in self.pupils:
                own = [d for d in self.days if start <= d <= end and d >= p["enrolled"]]
                if not own:
                    continue
                pm = self.marks.get(p["nc"], {})
                summary = {
                    "absentExcusedCount": sum(1 for d in own if pm.get(d, ("",))[0] == "absent-excused"),
                    "absentUnexcusedCount": sum(1 for d in own if pm.get(d, ("",))[0] == "absent-unexcused"),
                    "lateCount": sum(1 for d in own if pm.get(d, ("",))[0] == "late"),
                    "leftEarlyCount": sum(1 for d in own if pm.get(d, ("",))[0] == "left-early"),
                }
                absent = summary["absentExcusedCount"] + summary["absentUnexcusedCount"]
                summary["presentCount"] = len(own) - absent
                summary["attendancePercent"] = round(100 * (len(own) - absent) / len(own), 1)
                he = "hij" if p["boy"] else "zij"
                grades = []
                if p["leerjaar"] >= 3:
                    for subject, _name, offset in REPORT_SUBJECTS:
                        avg = round(max(4.0, min(9.8, 7.1 + 0.9 * p["ability"] + offset + self.rng.gauss(0, 0.35) + (0.1 if code == "2" else 0))), 1)
                        grades.append({"curriculumPlanId": self.plans[subject]["uuid"], "courseId": self.subject_courses[subject]["uuid"],
                                       "periodAverage": avg, "passed": avg >= 5.5, "teacherComment": None, "sourceGradeEntryIds": []})
                    weakest = min(grades, key=lambda g: g["periodAverage"])
                    weakest_name = next(s[1] for s in REPORT_SUBJECTS if self.plans[s[0]]["uuid"] == weakest["curriculumPlanId"])
                    if weakest["periodAverage"] < 6.0:
                        weakest["teacherComment"] = f"Hier oefenen we samen extra mee; thuis voorlezen of samen oefenen helpt {p['given']} ook."
                    comment = self.rng.choice([
                        f"{p['given']} werkt zelfstandig en helpt anderen graag. Bij {weakest_name.lower()} mag {he} nog iets meer tempo maken.",
                        f"{p['given']} is betrokken in de klas en stelt goede vragen. We werken dit halfjaar extra aan {weakest_name.lower()}.",
                        f"Het is fijn om te zien hoe {p['given']} groeit. {he.capitalize()} kan trots zijn op deze periode.",
                        f"{p['given']} heeft een goede werkhouding. Plannen en afmaken van het weektaakwerk vraagt nog aandacht.",
                    ])
                else:
                    comment = self.rng.choice([
                        f"{p['given']} speelt graag in de bouwhoek en maakt makkelijk contact met andere kinderen.",
                        f"{p['given']} luistert goed in de kring en vertelt enthousiast over wat {he} heeft meegemaakt.",
                        f"{p['given']} is gewend in de groep. We oefenen nog met het zelf aan- en uittrekken van de jas.",
                        f"{p['given']} knipt, plakt en tekent met veel plezier en werkt steeds langer geconcentreerd.",
                    ])
                self.b.add("report-card", {
                    "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "reportPeriodId": period["uuid"],
                    "cohortId": self.cohorts[p["class"]]["uuid"], "subjectGrades": grades,
                    # The readable copies the server writes on every save
                    # (ReportCardGradeLines), so the parent portal shows them.
                    "periodName": period["name"], "gradeLines": grade_lines(grades, self.names_by_uuid),
                    "attendanceSummary": summary,
                    "mentorComment": comment, "composedAt": stamp(end + dt.timedelta(days=5), 16, 0),
                    "lifecycle": "published-to-parents",
                })

    def add_group_plan(self) -> None:
        """The group plan, promoted from the register's curated seed."""
        fivesix = [p for p in self.pupils if p["class"] == "Groep 5/6"]
        self.ranked = sorted(fivesix, key=lambda p: p["ability"])
        closed = self.b.add("group-plan", {
            "cohortId": self.cohorts["Groep 5/6"]["uuid"], "subject": "technisch lezen", "period": "2025-2026 blok 3",
            "periodEndDate": "2026-04-15", "coordinatorId": "po-leerkracht-05",
            "resultsAnalysis": {"narrative": "Cito-toetsronde blok 3: methodetoetsen tonen een groep leerlingen die achterblijft op AVI/DMT.", "evidenceRefs": []},
            "goals": [{"goalId": "goal-1", "description": "90% van de groep behaalt het AVI-niveau passend bij leerjaar aan het einde van blok 3.", "status": "met"}],
            "supersedesId": None, "lifecycle": "closed",
        })
        basis_blok3 = self.b.add("group-plan-subgroup", {
            "groupPlanId": closed["uuid"], "name": "Basis, technisch lezen (blok 3)", "instructieniveau": "basis",
            "learnerIds": [self.ranked[0]["nc"], self.ranked[2]["nc"]],
            "differentiatedGoal": "AVI-niveau een stap verhogen via extra leestijd.",
            "approach": "Drie keer per week begeleid lezen in kleine groep.",
            "intendedOutcome": "Beide leerlingen behalen het volgende AVI-niveau.",
        })
        evaluation = self.b.add("group-plan-evaluation", {
            "groupPlanId": closed["uuid"], "evaluatedAt": "2026-04-14", "evaluatedBy": "po-leerkracht-05",
            "outcomes": [{"subgroupId": basis_blok3["uuid"], "outcome": "met", "narrative": "Beide leerlingen behaalden het beoogde AVI-niveau."}],
            "narrative": "Blok 3 geëvalueerd; de groep wordt voor blok 1 van volgend jaar opnieuw ingedeeld op basis van deze uitkomst.",
        })
        # Buckets are emitted in SCHEMAS order, so this plan loads before its subgroups either way.
        active = self.b.add("group-plan", {
            "cohortId": self.cohorts["Groep 5/6"]["uuid"], "subject": "technisch lezen", "period": "2026-2027 blok 1",
            "periodEndDate": "2026-10-16", "coordinatorId": "po-leerkracht-05",
            "resultsAnalysis": {"narrative": "Vervolg op blok 3 (zie de gekoppelde evaluatie): drie duidelijke instructieniveaus binnen de klas.", "evidenceRefs": [evaluation["uuid"]]},
            "goals": [{"goalId": "goal-1", "description": "Alle subgroepen tonen aantoonbare vooruitgang op AVI-niveau bij de volgende meting.", "status": "open"}],
            "supersedesId": closed["uuid"], "lifecycle": "active",
        })
        self.intensief = self.b.add("group-plan-subgroup", {
            "groupPlanId": active["uuid"], "name": "Intensief, technisch lezen", "instructieniveau": "intensief",
            "learnerIds": [self.ranked[0]["nc"], self.ranked[1]["nc"]],
            "differentiatedGoal": "Dagelijks 1-op-1 leesbegeleiding om de leesachterstand in te lopen.",
            "approach": "Dagelijks 15 minuten remedial teaching met de intern begeleider, aanvullend op de klassikale les.",
            "intendedOutcome": "Substantiële groei op DMT/AVI binnen dit blok; een ondersteuningsvraag als dat onvoldoende blijkt.",
        })
        self.b.add("group-plan-subgroup", {
            "groupPlanId": active["uuid"], "name": "Basis, technisch lezen", "instructieniveau": "basis",
            "learnerIds": [p["nc"] for p in self.ranked[2:-3]],
            "differentiatedGoal": "Leerlijn-tempo vasthouden.",
            "approach": "Reguliere klassikale leesinstructie volgens de methode.",
            "intendedOutcome": "Leerlingen blijven op het leerlijn-tempo.",
        })
        self.b.add("group-plan-subgroup", {
            "groupPlanId": active["uuid"], "name": "Verdiept, technisch lezen", "instructieniveau": "verdiept",
            "learnerIds": [p["nc"] for p in self.ranked[-3:]],
            "differentiatedGoal": "Uitdagende teksten boven leerjaarniveau.",
            "approach": "Verrijkingsopdrachten en zelfstandig verwerken van moeilijkere teksten.",
            "intendedOutcome": "Leerlingen blijven gemotiveerd en lezen boven leerjaarniveau.",
        })

    def add_care(self) -> None:
        """Support requests and dossier notes."""
        struggling = self.ranked[0]
        self.b.add("support-request", {
            "learnerId": struggling["nc"], "originGroupPlanSubgroupId": self.intensief["uuid"], "raisedBy": IB,
            "supportDomain": "Lezen en spelling (vermoeden van dyslexie)",
            "description": "Na twee blokken intensieve leesbegeleiding blijft de groei op DMT en AVI achter. Aanvraag voor een dyslexieonderzoek.",
            "urgency": "medium", "lifecycle": "submitted",
        })
        behaviour = next(p for p in self.pupils if p["class"] == "Groep 4")
        self.b.add("support-request", {
            "learnerId": behaviour["nc"], "raisedBy": IB, "supportDomain": "Gedrag en werkhouding",
            "description": "Vraag om observatie in de klas en advies over rust en structuur tijdens zelfstandig werken.",
            "urgency": "low", "lifecycle": "decided",
        })
        self.b.add("support-request", {
            "learnerId": self.signal["nc"], "raisedBy": IB, "supportDomain": "Verzuim en welbevinden",
            "description": "Na het verzuim in maart: afstemming met de jeugdverpleegkundige over wat er thuis speelt.",
            "urgency": "high", "lifecycle": "draft",
        })
        notes = [
            (struggling, "po-leerkracht-05", "2025-10-09", "observation", "Leest langzaam en raadt woorden bij het hardop lezen. Besproken met de intern begeleider.", "care-team-only"),
            (struggling, IB, "2025-11-20", "conversation", "Oudergesprek over de leesontwikkeling; ouders lezen thuis dagelijks tien minuten samen.", "care-team-only"),
            (self.signal, TEACHERS["Groep 7"][0][0], "2026-03-04", "phone-call-home", "Ouders gebeld over de afwezigheid; geen gehoor, voicemail ingesproken.", "care-team-only"),
            (self.signal, IB, "2026-03-23", "conversation", "Gesprek met ouders over het verzuim. Afspraken over ziekmelden voor 08.15 uur.", "care-team-only"),
            (behaviour, "po-leerkracht-07", "2025-09-25", "concern", "Heeft moeite om bij de les te blijven na de pauze; zit onrustig.", "team-visible"),
            (behaviour, "po-leerkracht-07", "2026-02-12", "positive", "Werkt met de time-timer veel geconcentreerder. Mooie vooruitgang.", "team-visible"),
            (self.ranked[-1], "po-leerkracht-06", "2026-01-15", "positive", "Leest boven niveau en helpt klasgenoten bij het voorlezen.", "team-visible"),
            (self.pupils[3], "po-leerkracht-01", "2025-09-05", "observation", "Went goed in de groep; speelt veel met de blokken en in de huishoek.", "team-visible"),
        ]
        for p, author, date, category, body, confidentiality in notes:
            self.b.add("dossier-note", {"learnerId": p["nc"], "authorId": author, "date": date, "category": category, "body": body,
                                        "confidentiality": confidentiality, "careTeamUserIds": [IB, self.teacher_on(p["class"], dt.date.fromisoformat(date))]})

    def add_parent_evenings(self) -> None:
        """The parent evenings, open for direct booking."""
        # Group 7's parent evening in the autumn after this school year, open for
        # booking: the teacher's availability is cut into free times parents pick
        # in the portal (direct-conference-booking). The free slots are what
        # ConferenceFreeSlotGenerator writes on `open-booking`, 10 minutes with 2
        # minutes between them.
        group7 = [p for p in self.pupils if p["class"] == "Groep 7"]
        teacher7 = TEACHERS["Groep 7"][0][0]
        evening = dt.date(2026, 10, 29)
        round7 = self.b.add("conference-round", {
            "name": "Oudergesprekken groep 7, oktober 2026", "cohortIds": [self.cohorts["Groep 7"]["uuid"]],
            "teacherIds": [teacher7], "slotDurationMinutes": 10, "bufferMinutes": 2,
            "bookingOpensAt": stamp(dt.date(2026, 9, 28), 8, 0), "bookingClosesAt": stamp(dt.date(2026, 10, 16), 17, 0),
            "invitedLearnerIds": [p["nc"] for p in group7], "invitedLearnerRefs": [p["profile"]["uuid"] for p in group7],
            "bookingMode": "direct", "maxBookingsPerChild": 1, "lifecycle": "booking-open",
        })
        self.b.add("teacher-availability", {
            "conferenceRoundId": round7["uuid"], "teacherId": teacher7,
            "blocks": [{"startsAt": stamp(evening, 18, 0), "endsAt": stamp(evening, 20, 0)}], "lifecycle": "submitted",
        })
        start = dt.datetime(evening.year, evening.month, evening.day, 18, 0, tzinfo=AMS)
        while start + dt.timedelta(minutes=10) <= dt.datetime(evening.year, evening.month, evening.day, 20, 0, tzinfo=AMS):
            end = start + dt.timedelta(minutes=10)
            self.b.add("conference-slot", {
                "conferenceRoundId": round7["uuid"], "teacherId": teacher7, "teacherName": "Meester Daan",
                "startsAt": start.isoformat(), "endsAt": end.isoformat(),
                "slotLabel": f"{start:%d-%m-%Y %H:%M}-{end:%H:%M}, Meester Daan",
                "eligibleLearnerRefs": [p["profile"]["uuid"] for p in group7], "location": "Lokaal groep 7",
                "lifecycle": "free",
            })
            start = end + dt.timedelta(minutes=2)

    def add_portal_records(self) -> None:
        """The school calendar, homework and hand-ins, then the story and the derived lines."""
        for title, starts, ends, kind, groups, description in SCHOOL_EVENTS:
            self.b.add("school-event", {
                "title": title, "description": description, "startsAt": starts, "endsAt": ends, "kind": kind,
                "audience": "groups" if groups else "school", "schoolId": self.school["uuid"],
                "cohortIds": [self.cohorts[g]["uuid"] for g in groups or []],
            })
        homework_rng = random.Random(20261002)
        for name, leerjaren, *_rest in CLASSES:
            if max(leerjaren) < 3:
                continue
            members = sorted((p for p in self.pupils if p["class"] == name), key=lambda p: p["nc"])
            for index, (code, title, due, instructions) in enumerate(HOMEWORK):
                assignment = self.b.add("assignment", {
                    "title": title, "instructions": instructions, "courseId": self.subject_courses[code]["uuid"],
                    "cohortId": self.cohorts[name]["uuid"], "dueAt": stamp(dt.date.fromisoformat(due), 8, 30), "maxPoints": 10,
                    "allowLateSubmission": True, "lifecycle": "published",
                    # What AssignmentLearnerRefsStamp writes on a live save: the group's pupils.
                    "learnerRefs": [p["profile"]["uuid"] for p in members],
                })
                share = 0.85 if index == 0 else 0.3
                for p in members:
                    if homework_rng.random() >= share:
                        continue
                    late = index == 0 and homework_rng.random() < 0.15
                    handed = dt.date.fromisoformat(due) + dt.timedelta(days=1 if late else -1)
                    self.b.add("submission", {
                        "assignmentId": assignment["uuid"], "learnerIds": [p["nc"]], "learnerRefs": [p["profile"]["uuid"]],
                        "learnerRef": p["profile"]["uuid"], "submittedAt": stamp(handed, 19, 0), "lifecycle": "late" if late else "submitted",
                    })

        add_sami(self.b, self.pupils, self.cohorts, self.sessions, self.days, self.periods, self.plans, self.subject_courses, self.names_by_uuid)
        add_story(self.b, self.pupils, self.cohorts, self.school, self.subject_courses, self.names_by_uuid)

        stamp_group_labels(self.b)
        add_report_subject_grades(self.b)
        add_conference_invitations(self.b)
        add_detail_records(self.b, self.pupils, self.subject_courses)
        # attendance-warns-before-the-threshold: added after every other object, so no uuid moves.
        add_nearing_pupils(self.b, self.pupils, self.cohorts)
        # learner-list-and-page-follow-the-boards: groep 7's Monday on the list board, after every other object.
        add_group7_today(self.b, self.pupils, self.cohorts)
        # leave-requests-decided-by-the-school: added last, so no uuid moves.
        add_leave_requests(self.b, LEAVE_REQUESTS)
        # today-first-per-school-role: the intern begeleider's plan that ends on Friday, after every other object.
        add_tess_plan(self.b, self.pupils, self.cohorts)
        stamp_group_labels(self.b)

    def assemble(self) -> dict:
        """The profile file's content."""
        for cohort in self.cohorts.values():
            del cohort["_room"]
        objects = {name: rows for name, rows in self.b.buckets.items() if rows}
        total = sum(len(rows) for rows in objects.values())
        return {
            "openapi": "3.0.0",
            "info": {
                "title": "Learniq example set: Primary school",
                "version": "1.0.0",
                "description": "Basisschool De Wilgenboom, a fictional primary school in the fictional town of Zuiddrecht, through the 2025-2026 school year and the first weeks of 2026-2027 that its designed parent portal shows.",
            },
            "x-openregister": {
                "type": "profile",
                "app": "learniq",
                "profile": {
                    "id": SET,
                    "segment": SET,
                    "label": "Primary school",
                    "description": "A fictional primary school with groups 1 to 8, pupils, guardians and one full school year.",
                    "order": 1,
                    "objectCount": total,
                    "icon": "SchoolOutline",
                },
                "description": (
                    "An example set an operator picks in the first-time setup wizard (ADR-042, decision D21). NEVER imported on install. "
                    "Every object carries @self.configuration/register/schema and a fixed uuid in the ee01 namespace, so the import resolves "
                    "the live learniq register without this descriptor declaring components.registers (which would re-point the register at "
                    "this profile config id and overwrite its authorization block), a second load adds nothing, and occ "
                    "learniq:example-set:remove po removes exactly these objects. Generated by scripts/example-sets/po.py; the contract is "
                    "openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md. Every person, address, school and code in it is fictional."
                ),
                "seedData": {
                    "description": (
                        "One school with two locations, seven classes for groups 1 to 8 (5 and 6 combined), about 200 pupils and their "
                        "guardians, staff and subject teachers, a school day per class per day of 2025-2026 with the absences recorded, "
                        "two report periods with report cards, Cito and doorstroomtoets results, a group plan, support requests and dossier notes, "
                        "group 7's and group 4's parent evenings open for booking with free times parents pick in the portal, and the "
                        "Hulstkamp family's autumn of 2026 (absence reports, marks, the October calendar, homework) that the parent portal design shows."
                    ),
                    "objects": objects,
                },
            },
            "paths": {},
            "components": {},
            # The PDFs the load attaches to these rows (ExampleSetFiles); the import never reads this key.
            "x-example-files": example_files(objects),
        }


def add_sami(b: Builder, pupils: list[dict], cohorts: dict, sessions: dict, days: list[dt.date],
             periods: list[dict], plans: dict, subject_courses: dict, names_by_uuid: dict) -> None:
    """Vera Hulstkamp's younger brother Sami, in groep 4 with juf Esra (site-guardian-portal-design,
    example-sets-are-the-four-schools: the designed portal shows him in groep 4).

    The guardian overview switches between children, and the seeded guardian
    Fatima Hulstkamp had one. Sami is added after every other object and draws
    no number from the main random stream, so no existing uuid or value moves:
    the e2e pins Vera's profile uuid.
    """
    vera = next(p for p in pupils if p["given"] == "Vera" and p["surname"] == "Hulstkamp")
    group = cohorts["Groep 4"]
    nc = f"po-leerling-{len(pupils) + 1:03d}"
    enrolled = dt.date(2023, 3, 14)
    profile = b.add("learner-profile", {
        "ncUserId": nc, "givenName": "Sami", "familyName": "Hulstkamp", "birthDate": "2019-03-14",
        "schoolId": vera["profile"]["schoolId"], "roles": ["learner"],
        "parentIds": list(vera["profile"]["parentIds"]), "guardianRefs": list(vera["profile"]["guardianRefs"]),
        "address": vera["address"], "emergencyContacts": [], "allergies": None, "medicalConditions": None,
        "beeldmateriaalConsent": {"website": True, "socialMedia": False, "schoolgids": True, "classPhoto": True, "video": True},
        "lifecycle": "active",
    })
    group["learnerIds"].append(nc)
    b.add("enrolment", {
        "learnerId": nc, "learnerRef": profile["uuid"], "courseId": group["courseId"], "source": "admission",
        "cohortId": group["uuid"], "cohortName": group["name"], "lifecycle": "active",
        "inschrijvingDate": enrolled.isoformat(), "volgnummer": len(pupils) + 1, "locationId": group["locationId"], "leerjaar": 4,
    })

    # One day ill in January, reported and excused, so the figures are not all zero.
    ill = next(d for d in days if d >= dt.date(2026, 1, 13))
    teacher = TEACHERS["Groep 4"][0][0]
    b.add("attendance-record", {
        "sessionId": sessions[("Groep 4", ill)]["uuid"], "learnerId": nc, "learnerRef": profile["uuid"],
        "cohortId": group["uuid"], "status": "absent-excused", "minutesAttended": 0, "markedBy": teacher,
        "markedAt": stamp(ill, 8, 40), "reason": "Ziek gemeld door ouder", "excuseRequestId": None,
        "lateMinutes": None, "absenceReasonKind": "illness",
    })
    b.add("attendance-summary", {
        "learnerId": nc, "learnerRef": profile["uuid"], "schoolYear": YEAR,
        "absentDays": 1, "absentAuthorisedDays": 1, "absentUnauthorisedDays": 0, "lateCount": 0, "lateMinutes": 0,
        "updatedAt": stamp(LAST_DAY, 18, 0),
        "teacherIds": sorted(set(group["teacherIds"]) | {a["teacherId"] for a in group["teacherAssignments"]}),
    })

    # His report cards: grades from their own random stream, attendance counted from his own marks.
    sami_rng = random.Random(20261003)
    for (code, _label, start, end), period in zip(PERIODS, periods):
        own = [d for d in days if start <= d <= end]
        excused = 1 if start <= ill <= end else 0
        summary = {"absentExcusedCount": excused, "absentUnexcusedCount": 0, "lateCount": 0, "leftEarlyCount": 0,
                   "presentCount": len(own) - excused, "attendancePercent": round(100 * (len(own) - excused) / len(own), 1)}
        grades = []
        for subject, _name, offset in REPORT_SUBJECTS:
            avg = round(max(4.0, min(9.8, 7.4 + offset + sami_rng.gauss(0, 0.35) + (0.1 if code == "2" else 0))), 1)
            grades.append({"curriculumPlanId": plans[subject]["uuid"], "courseId": subject_courses[subject]["uuid"],
                           "periodAverage": avg, "passed": avg >= 5.5, "teacherComment": None, "sourceGradeEntryIds": []})
        b.add("report-card", {
            "learnerId": nc, "learnerRef": profile["uuid"], "reportPeriodId": period["uuid"], "cohortId": group["uuid"],
            "subjectGrades": grades, "periodName": period["name"], "gradeLines": grade_lines(grades, names_by_uuid),
            "attendanceSummary": summary,
            "mentorComment": "Sami leest steeds vlotter en vertelt graag over wat hij heeft gelezen.",
            "composedAt": stamp(end + dt.timedelta(days=5), 16, 0), "lifecycle": "published-to-parents",
        })

    # The homework of groep 4 names him, as AssignmentLearnerRefsStamp would.
    for assignment in b.buckets["assignment"]:
        if assignment["cohortId"] == group["uuid"]:
            assignment["learnerRefs"].append(profile["uuid"])


# The designed portal's story (example-sets-are-the-four-schools): Monday 5 October 2026, the first autumn of
# school year 2026-2027. The boards under school-design/wilgenboom show these people, dates and numbers.
STORY_YEAR = "2026-2027"
STORY_TODAY = dt.date(2026, 10, 5)
# Vera's last report on the board (Rapport 2, June 2026): the grades and the teacher's words.
VERA_REPORT = {
    "PO-REK": 7.9, "PO-TAAL": 8.3, "PO-SPEL": 7.9, "PO-TL": 7.7, "PO-BL": 7.7, "PO-WO": 8.2,
}
VERA_REPORT_COMMENT = (
    "Vera heeft een goede werkhouding en helpt anderen graag. Plannen van het weektaakwerk vraagt nog aandacht; "
    "daar oefenen we in groep 7 verder mee."
)
# School events of the first weeks of 2026-2027: (title, start, end, kind, groups or None, description).
STORY_EVENTS = [
    ("Naar de kinderboerderij", "2026-10-07T10:00:00+02:00", "2026-10-07T12:00:00+02:00", "trip", ["Groep 7"], "Laarzen en een regenjas mee."),
    ("Studiedag", "2026-10-09", None, "study-day", None, "Alle kinderen zijn die dag vrij."),
    ("Boekenmarkt op het plein", "2026-10-14T12:30:00+02:00", "2026-10-14T14:00:00+02:00", "event", None, "Kinderen verkopen en ruilen boeken die ze uit hebben. Bij regen in de hal."),
    ("Ouderavond", "2026-10-29T18:00:00+01:00", "2026-10-29T20:00:00+01:00", "parent-evening", None, "Tien minuten met de leerkracht. Kies een tijd in Mijn Wilgenboom."),
]
# The holidays of 2026-2027 that a parent plans around: (title, first day, last day, description). Added
# after STORY_EVENTS so the uuids of every earlier school event stay where they were.
SCHOOL_HOLIDAYS = [
    ("Herfstvakantie", "2026-10-17", "2026-10-25", "De school is dicht."),
    ("Kerstvakantie", "2026-12-19", "2027-01-03", "De school is dicht. Maandag 4 januari beginnen we weer."),
]
# Homework for groep 7 this week: (subject course code, title, due date, instructions).
STORY_HOMEWORK = [
    ("PO-TAAL", "Spreekbeurt voorbereiden", "2026-10-06", "Vera is op 13 oktober aan de beurt."),
    ("PO-WO", "Topografie: Zuid-Holland", "2026-10-08", "Oefenen met de kaart is genoeg."),
    ("PO-TL", "Een kwartier lezen", "2026-10-16", "Elke dag een kwartier lezen, in de Kinderboekenweek."),
]


# De Wilgenboom's papers (guardian-reports-and-documents T6): title, audience, lifecycle, published at, and the
# lines of the PDF a published one carries (None: no file).
SCHOOL_PAPERS = [
    ("Schoolgids 2026-2027", "guardians", "published", "2026-08-24T09:00:00+02:00"),
    ("Jaarkalender 2026-2027", "guardians", "published", "2026-08-24T09:00:00+02:00"),
    ("Nieuwsbrief oktober (concept)", "staff", "draft", None),
]
SCHOOL_PAPER_LINES = {
    "Schoolgids 2026-2027": [
        "Basisschool De Wilgenboom, Zuiddrecht",
        "",
        "Onze school: groep 1 tot en met 8 op twee locaties, ongeveer 200 leerlingen.",
        "Schooltijden: maandag tot en met vrijdag van 8.30 tot 14.15 uur. De deur gaat om 8.20 uur open.",
        "Ziekmelden: in het ouderportaal voor 8.30 uur, onder Ziek of afwezig melden.",
        "Verlof buiten de vakanties: vraag het aan in het ouderportaal, uiterlijk acht weken van tevoren.",
        "Oudergesprekken: twee keer per jaar, u kiest zelf een tijd in het portaal.",
        "Rapporten: in februari en juli, te lezen onder Rapporten en documenten.",
    ],
    "Jaarkalender 2026-2027": [
        "Basisschool De Wilgenboom, Zuiddrecht",
        "",
        "Herfstvakantie: 17 tot en met 25 oktober 2026",
        "Kerstvakantie: 19 december 2026 tot en met 3 januari 2027",
        "Voorjaarsvakantie: 13 tot en met 21 februari 2027",
        "Meivakantie: 24 april tot en met 9 mei 2027",
        "Zomervakantie: 17 juli tot en met 29 augustus 2027",
        "",
        "Rapport 1: februari 2027. Rapport 2: juli 2027.",
        "Oudergesprekken: oktober 2026 en maart 2027.",
    ],
}
DUTCH_MONTHS = ["januari", "februari", "maart", "april", "mei", "juni", "juli", "augustus", "september", "oktober", "november", "december"]
# The children whose report cards carry their PDF: the Hulstkamp family of the parent portal boards.
FILED_FAMILY = "Hulstkamp"


def example_files(buckets: dict[str, list[dict]]) -> list[dict]:
    """The files the load attaches (guardian-reports-and-documents T6): a PDF of each published report card
    of Vera and Sami Hulstkamp, and of each published school paper. Draws no random number."""
    profiles = {p["uuid"]: p for p in buckets.get("learner-profile", [])}
    files = []
    for card in buckets.get("report-card", []):
        child = profiles.get(card["learnerRef"], {})
        if child.get("familyName") != FILED_FAMILY or card.get("lifecycle") != "published-to-parents":
            continue
        month = DUTCH_MONTHS[int(card["composedAt"][5:7]) - 1]
        name = f"{card['periodName']}, {month} {card['composedAt'][:4]}"
        child_name = f"{child['givenName']} {child['familyName']}"
        files.append({
            "uuid": card["uuid"], "schema": "report-card", "fileName": name + ".pdf",
            "title": f"{name}: {child_name}",
            "lines": ["Basisschool De Wilgenboom", "", *card.get("gradeLines", []), "", card.get("mentorComment") or ""],
        })
    for paper in buckets.get("school-document", []):
        lines = SCHOOL_PAPER_LINES.get(paper["title"])
        if paper.get("lifecycle") != "published" or lines is None:
            continue
        files.append({"uuid": paper["uuid"], "schema": "school-document", "fileName": paper["title"] + ".pdf", "title": paper["title"], "lines": lines})
    return files


def add_story(b: Builder, pupils: list[dict], cohorts: dict, school: dict, subject_courses: dict, names_by_uuid: dict) -> None:
    """The Hulstkamp family's autumn of 2026, as the designed portal shows it.

    Added after every other object, with no random numbers, so no existing uuid
    or value moves. Fatima Hulstkamp reports Sami ill today and the teacher sees
    it; Vera was ill on 1 October and at the dentist on 24 September; Sami was
    ill on 11 September; Vera's parent-evening time is booked and confirmed.
    """
    HulstkampStory(b, pupils, cohorts, school, subject_courses, names_by_uuid).add()


class HulstkampStory:
    """The objects of the Hulstkamp family's autumn of 2026, added in a fixed order."""

    def __init__(self, b: Builder, pupils: list[dict], cohorts: dict, school: dict, subject_courses: dict, names_by_uuid: dict) -> None:
        self.b = b
        self.pupils = pupils
        self.cohorts = cohorts
        self.school = school
        self.subject_courses = subject_courses
        self.names_by_uuid = names_by_uuid
        self.vera = next(p for p in self.pupils if p["given"] == "Vera" and p["surname"] == "Hulstkamp")
        self.sami = next(o for o in self.b.buckets["learner-profile"] if o.get("givenName") == "Sami" and o.get("familyName") == "Hulstkamp")
        self.fatima = next(g for g in self.vera["guardians"] if g["givenName"] == "Fatima")
        self.group7, self.group4 = self.cohorts["Groep 7"], self.cohorts["Groep 4"]
        self.daan, self.esra = TEACHERS["Groep 7"][0][0], TEACHERS["Groep 4"][0][0]
        self.vera_ref, self.sami_ref = self.vera["profile"]["uuid"], self.sami["uuid"]

    def add(self) -> None:
        self.update_report_card()
        self.add_story_sessions()
        self.add_absence_reports()
        self.add_attendance_summaries()
        self.book_vera_parent_evening()
        self.add_group4_parent_evening()
        self.add_school_calendar()
        self.add_group7_homework()
        self.add_permission_slips()
        self.add_school_papers()

    def update_report_card(self) -> None:
        """Vera's report 2 of June 2026 carries the grades on the board."""
        period2 = next(p for p in self.b.buckets["report-period"] if p["periodCode"] == "2")
        card = next(c for c in self.b.buckets["report-card"] if c["learnerRef"] == self.vera_ref and c["reportPeriodId"] == period2["uuid"])
        by_course = {c["uuid"]: code for code, c in self.subject_courses.items()}
        for grade in card["subjectGrades"]:
            value = VERA_REPORT[by_course[grade["courseId"]]]
            grade["periodAverage"] = value
            grade["passed"] = value >= 5.5
            grade["teacherComment"] = None
        card["gradeLines"] = grade_lines(card["subjectGrades"], self.names_by_uuid)
        card["mentorComment"] = VERA_REPORT_COMMENT

    def add_story_sessions(self) -> None:
        """A school day per story date for both groups, so every mark has its session."""
        story_days = [dt.date(2026, 9, 11), dt.date(2026, 9, 15), dt.date(2026, 9, 24), dt.date(2026, 10, 1), STORY_TODAY]
        self.sessions = {}
        for name in ("Groep 4", "Groep 7"):
            cohort = self.cohorts[name]
            for day in story_days:
                end_h, end_m = (12, 15) if day.weekday() == 2 else (14, 15)
                self.sessions[(name, day)] = self.b.add("session", {
                    "cohortId": cohort["uuid"], "courseId": cohort["courseId"],
                    "title": f"{name}, {DAG[day.weekday()]} {day.day} {MAAND[day.month - 1]} {day.year}",
                    "startsAt": stamp(day, 8, 30), "endsAt": stamp(day, end_h, end_m),
                    "location": "Lokaal " + name.lower(), "roomId": cohort["_room"],
                    "lifecycle": "in-progress" if day == STORY_TODAY else "completed",
                })

        # Vera's gym lesson today (boards MijnOverzicht and Detail: "Gym om 13.15 uur"), in the gym with the
        # subject teacher's course. Added after the school days, so no earlier uuid moves.
        gym_room = next(r for r in self.b.buckets["room"] if r["code"] == "GYM")
        gym_course = next(c for c in self.b.buckets["course"] if c["code"] == "PO-BEW")
        self.b.add("session", {
            "cohortId": self.group7["uuid"], "courseId": gym_course["uuid"], "title": "Gym",
            "startsAt": stamp(STORY_TODAY, 13, 15), "endsAt": stamp(STORY_TODAY, 14, 0),
            "location": gym_room["name"], "roomId": gym_room["uuid"], "lifecycle": "scheduled",
        })

    def excuse(self, child_ref: str, child_nc: str, day: dt.date, reason: str, kind: str, decided_by: str | None,
               decided_at: str | None, submitted_at_note: str | None = None) -> dict:
        return self.b.add("excuse-request", {
            "learnerId": child_nc, "learnerRef": child_ref,
            "submittedBy": self.fatima["ncUserId"], "submittedByRef": self.fatima["uuid"],
            "dateFrom": day.isoformat(), "dateTo": day.isoformat(), "reason": reason, "reasonKind": kind,
            "submittedAuthLevel": "basic", "decidedBy": decided_by, "decidedAt": decided_at,
            "decisionNote": submitted_at_note, "lifecycle": "approved" if decided_by else "submitted",
        })

    def mark(self, name: str, child_nc: str, child_ref: str, day: dt.date, status: str, by: str, at: tuple[int, int],
             reason: str, request: dict | None, minutes: int | None, late: int | None = None, kind: str | None = None) -> None:
        self.b.add("attendance-record", {
            "sessionId": self.sessions[(name, day)]["uuid"], "learnerId": child_nc, "learnerRef": child_ref,
            "cohortId": self.cohorts[name]["uuid"], "status": status, "minutesAttended": minutes, "markedBy": by,
            "markedAt": stamp(day, *at), "reason": reason, "excuseRequestId": request["uuid"] if request else None,
            "lateMinutes": late, "absenceReasonKind": kind,
        })

    def add_absence_reports(self) -> None:
        """The absence reports on the board, newest first there; oldest first here, with their marks."""
        sami_sep = self.excuse(self.sami_ref, self.sami["ncUserId"], dt.date(2026, 9, 11), "Ziek", "illness", self.esra, stamp(dt.date(2026, 9, 11), 8, 25))
        vera_dentist = self.excuse(self.vera_ref, self.vera["nc"], dt.date(2026, 9, 24), "Tandarts, 10.30 tot 11.30 uur", "medical-appointment",
                                   self.daan, stamp(dt.date(2026, 9, 23), 15, 45))
        vera_ill = self.excuse(self.vera_ref, self.vera["nc"], dt.date(2026, 10, 1), "Vera heeft koorts", "illness", self.daan, stamp(dt.date(2026, 10, 1), 8, 20))
        # Today's report is not decided yet, and juf Esra saw it at 8.12 when she opened the register of groep 4
        # (absence-reports-seen-and-ended T6: "Gezien door juf Esra om 8.12 uur", as ReportSeenStamp writes it).
        sami_today = self.excuse(self.sami_ref, self.sami["ncUserId"], STORY_TODAY, "Sami heeft buikgriep", "illness", None, None)
        sami_today.update({"seenBy": self.esra, "seenAt": stamp(STORY_TODAY, 8, 12)})

        self.mark("Groep 4", self.sami["ncUserId"], self.sami_ref, dt.date(2026, 9, 11), "absent-excused", self.esra, (8, 25), "Ziek gemeld door ouder", sami_sep, 0, kind="illness")
        self.mark("Groep 7", self.vera["nc"], self.vera_ref, dt.date(2026, 9, 15), "late", self.daan, (8, 50), "Te laat binnengekomen", None, 335, late=10)
        self.mark("Groep 7", self.vera["nc"], self.vera_ref, dt.date(2026, 9, 24), "left-early", self.daan, (10, 30), "Tandarts", vera_dentist, 285, kind="appointment")
        self.mark("Groep 7", self.vera["nc"], self.vera_ref, dt.date(2026, 10, 1), "absent-excused", self.daan, (8, 20), "Ziek gemeld door ouder", vera_ill, 0, kind="illness")
        self.mark("Groep 4", self.sami["ncUserId"], self.sami_ref, STORY_TODAY, "absent-excused", self.esra, (8, 12), "Ziek gemeld door ouder", sami_today, 0, kind="illness")

    def add_attendance_summaries(self) -> None:
        """The figures for 2026-2027 so far: Vera 1 day ill (the dentist counts as hours), late once for 10 minutes;
        Sami 2 days ill."""
        for child_nc, child_ref, cohort, days_absent, lates, late_minutes in (
            (self.vera["nc"], self.vera_ref, self.group7, 1, 1, 10),
            (self.sami["ncUserId"], self.sami_ref, self.group4, 2, 0, 0),
        ):
            self.b.add("attendance-summary", {
                "learnerId": child_nc, "learnerRef": child_ref, "schoolYear": STORY_YEAR,
                "absentDays": days_absent, "absentAuthorisedDays": days_absent, "absentUnauthorisedDays": 0,
                "lateCount": lates, "lateMinutes": late_minutes, "updatedAt": stamp(STORY_TODAY, 8, 12),
                # attendance-warns-before-the-threshold: no hours without permission in the last four weeks.
                **window_fields(0.0),
                "teacherIds": sorted(set(cohort["teacherIds"]) | {a["teacherId"] for a in cohort["teacherAssignments"]}),
            })

    def book_vera_parent_evening(self) -> None:
        """Vera's parent-evening time: the first free time of groep 7's round, booked by Fatima and confirmed."""
        round7 = next(r for r in self.b.buckets["conference-round"] if self.group7["uuid"] in r["cohortIds"])
        first = min((s for s in self.b.buckets["conference-slot"] if s["conferenceRoundId"] == round7["uuid"]), key=lambda s: s["startsAt"])
        first.update({
            "learnerId": self.vera["nc"], "learnerRef": self.vera_ref, "guardianRef": self.fatima["uuid"],
            "bookedAt": stamp(dt.date(2026, 9, 30), 20, 14), "acknowledgedAt": stamp(STORY_TODAY, 8, 40),
            "location": "Lokaal groep 7", "lifecycle": "acknowledged",
        })

    def add_group4_parent_evening(self) -> None:
        """Groep 4's parent evening, the same Thursday, with juf Esra. Sami has no time yet."""
        members4 = [p for p in self.pupils if p["class"] == "Groep 4"]
        refs4 = [p["profile"]["uuid"] for p in members4] + [self.sami_ref]
        evening = dt.date(2026, 10, 29)
        round4 = self.b.add("conference-round", {
            "name": "Oudergesprekken groep 4, oktober 2026", "cohortIds": [self.group4["uuid"]],
            "teacherIds": [self.esra], "slotDurationMinutes": 10, "bufferMinutes": 2,
            "bookingOpensAt": stamp(dt.date(2026, 9, 28), 8, 0), "bookingClosesAt": stamp(dt.date(2026, 10, 16), 17, 0),
            "invitedLearnerIds": [p["nc"] for p in members4] + [self.sami["ncUserId"]], "invitedLearnerRefs": refs4,
            "bookingMode": "direct", "maxBookingsPerChild": 1, "lifecycle": "booking-open",
        })
        self.b.add("teacher-availability", {
            "conferenceRoundId": round4["uuid"], "teacherId": self.esra,
            "blocks": [{"startsAt": stamp(evening, 18, 0), "endsAt": stamp(evening, 20, 0)}], "lifecycle": "submitted",
        })
        start = dt.datetime(evening.year, evening.month, evening.day, 18, 0, tzinfo=AMS)
        while start + dt.timedelta(minutes=10) <= dt.datetime(evening.year, evening.month, evening.day, 20, 0, tzinfo=AMS):
            end = start + dt.timedelta(minutes=10)
            self.b.add("conference-slot", {
                "conferenceRoundId": round4["uuid"], "teacherId": self.esra, "teacherName": "Juf Esra",
                "startsAt": start.isoformat(), "endsAt": end.isoformat(),
                "slotLabel": f"{start:%d-%m-%Y %H:%M}-{end:%H:%M}, Juf Esra",
                "eligibleLearnerRefs": refs4, "location": "Lokaal groep 4", "lifecycle": "free",
            })
            start = end + dt.timedelta(minutes=2)

    def add_school_calendar(self) -> None:
        """The school calendar of October 2026."""
        for title, starts, ends, kind, groups, description in STORY_EVENTS:
            self.b.add("school-event", {
                "title": title, "description": description, "startsAt": starts, "endsAt": ends, "kind": kind,
                "audience": "groups" if groups else "school", "schoolId": self.school["uuid"],
                "cohortIds": [self.cohorts[g]["uuid"] for g in groups or []],
            })
        for title, starts, ends, description in SCHOOL_HOLIDAYS:
            self.b.add("school-event", {
                "title": title, "description": description, "startsAt": starts, "endsAt": ends, "kind": "holiday",
                "audience": "school", "schoolId": self.school["uuid"], "cohortIds": [],
            })

    def add_group7_homework(self) -> None:
        """Groep 7's homework this week."""
        members7 = [p["profile"]["uuid"] for p in sorted((p for p in self.pupils if p["class"] == "Groep 7"), key=lambda p: p["nc"])]
        for code, title, due, instructions in STORY_HOMEWORK:
            self.b.add("assignment", {
                "title": title, "instructions": instructions, "courseId": self.subject_courses[code]["uuid"],
                "cohortId": self.group7["uuid"], "dueAt": stamp(dt.date.fromisoformat(due), 8, 30), "maxPoints": 10,
                "allowLateSubmission": True, "lifecycle": "published", "learnerRefs": members7,
            })

    def add_permission_slips(self) -> None:
        """Groep 7's permission slips (permission-slips): the trip to the Openluchtmuseum, open and to answer by
        16 October, which nobody has answered yet so Fatima can answer for Vera; and September's sports day,
        closed, with every pupil but the last four answered by their first guardian, every fifth of them no."""
        members7 = sorted((p for p in self.pupils if p["class"] == "Groep 7"), key=lambda p: p["nc"])
        refs7 = [p["profile"]["uuid"] for p in members7]
        self.b.add("permission-request", {
            "title": "Schoolreisje naar het Openluchtmuseum",
            "explanation": "Groep 7 gaat op donderdag 22 oktober met de bus naar het Openluchtmuseum in Arnhem. We vertrekken om 8.45 uur en zijn om 15.30 uur terug. Neem een lunchpakket mee.",
            "happensOn": "2026-10-22", "cohortId": self.group7["uuid"], "learnerRefs": refs7,
            "respondBy": stamp(dt.date(2026, 10, 16), 17, 0), "treatSilenceAsRefusal": True, "lifecycle": "open",
        })
        sports = self.b.add("permission-request", {
            "title": "Sportdag op het sportpark",
            "explanation": "Groep 7 doet op woensdag 23 september mee aan de sportdag op sportpark De Vliet. We lopen er samen heen.",
            "happensOn": "2026-09-23", "cohortId": self.group7["uuid"], "learnerRefs": refs7,
            "respondBy": stamp(dt.date(2026, 9, 18), 17, 0), "treatSilenceAsRefusal": True, "lifecycle": "closed",
        })
        for index, pupil in enumerate(members7[:-4]):
            self.b.add("permission-response", {
                "permissionRequestId": sports["uuid"], "learnerRef": pupil["profile"]["uuid"],
                "answer": "no" if index % 5 == 4 else "yes", "answeredByRef": pupil["guardians"][0]["uuid"],
                "answeredAt": stamp(dt.date(2026, 9, 14 + index % 4), 19, 10 + index), "assuranceLevel": "substantial",
            })

    def add_school_papers(self) -> None:
        """De Wilgenboom's two papers for parents (guardian-reports-and-documents T6): the school guide and the
        year calendar, published for guardians, and a draft newsletter that stays inside the school. Their PDFs
        are declared in the descriptor's x-example-files (example_files)."""
        for title, audience, lifecycle, published in SCHOOL_PAPERS:
            self.b.add("school-document", {
                "title": title, "schoolId": self.school["uuid"], "audience": audience, "lifecycle": lifecycle,
                "publishedAt": published,
            })


# attendance-warns-before-the-threshold (board wilgenboom/LqRoleC): the pupils the head of school is warned about.
PO_LIMIT_HOURS = 16
PO_WARN_AT_HOURS = 4
# Per pupil: given name, family name, birth date, guardian's given name (None: an existing pupil) and the story
# days of groep 7 they missed without permission. A school day runs 08:30 to 14:15, so a missed day is 5,75
# lesuren and the counts read 5,8 and 11,5 where the board rounds to 6 and 12.
NEARING_PUPILS = [
    ("Finn", "Weidewijk", None, None, [dt.date(2026, 9, 24)]),
    ("Ryan", "Maas", "2015-11-02", "Linda", [dt.date(2026, 9, 15), dt.date(2026, 10, 1)]),
]


def window_fields(hours: float) -> dict:
    """The fields UnauthorisedHoursWindow writes on the summary of the current school year."""
    hours = float(Decimal(str(hours)).quantize(Decimal("0.1"), rounding=ROUND_HALF_UP))
    shown = str(int(hours)) if hours == int(hours) else str(hours).replace(".", ",")
    return {
        "unauthorisedHoursWindow": hours, "thresholdHours": PO_LIMIT_HOURS,
        "windowLabel": f"{shown} van {PO_LIMIT_HOURS} uur",
        "thresholdNearing": PO_WARN_AT_HOURS <= hours < PO_LIMIT_HOURS,
    }


def add_nearing_pupils(b: Builder, pupils: list[dict], cohorts: dict) -> None:
    """Finn Weidewijk and Ryan Maas of groep 7 near the leerplicht limit on Monday 5 October 2026.

    Ryan and his mother are new; Finn is a generated pupil. Each missed story day of groep 7 is an
    unexcused attendance record on that day's lesson, and the summary of 2026-2027 carries the
    window count the recount computes from them. Added after every other object and with no
    random numbers, so no existing uuid or value moves.
    """
    group = cohorts["Groep 7"]
    lessons = {s["startsAt"][:10]: s for s in b.buckets["session"] if s["cohortId"] == group["uuid"] and s["startsAt"] >= "2026-08"}
    teacher = TEACHERS["Groep 7"][0][0]
    for given, family, birth, guardian_name, missed in NEARING_PUPILS:
        nc, ref = nearing_pupil(b, pupils, group, (given, family, birth, guardian_name))
        hours = 0.0
        for day in missed:
            lesson = lessons[day.isoformat()]
            b.add("attendance-record", {
                "sessionId": lesson["uuid"], "learnerId": nc, "learnerRef": ref, "cohortId": group["uuid"],
                "status": "absent-unexcused", "minutesAttended": 0, "markedBy": teacher, "markedAt": stamp(day, 8, 40),
                "reason": "Niet op school, niet afgemeld", "excuseRequestId": None, "lateMinutes": None, "absenceReasonKind": None,
            })
            hours += minutes_of(day) / 60
        b.add("attendance-summary", {
            "learnerId": nc, "learnerRef": ref, "schoolYear": STORY_YEAR,
            "absentDays": len(missed), "absentAuthorisedDays": 0, "absentUnauthorisedDays": len(missed),
            "lateCount": 0, "lateMinutes": 0, "updatedAt": stamp(STORY_TODAY, 6, 0), **window_fields(hours),
            "teacherIds": sorted(set(group["teacherIds"]) | {a["teacherId"] for a in group["teacherAssignments"]}),
        })


def nearing_pupil(b: Builder, pupils: list[dict], group: dict, person: tuple) -> tuple[str, str]:
    """The pupil's account id and profile uuid: an existing pupil of the group, or a new one with a guardian."""
    given, family, birth, guardian_name = person
    if birth is None:
        p = next(p for p in pupils if p["given"] == given and p["surname"] == family and p["class"] == group["name"])
        return p["nc"], p["profile"]["uuid"]
    profiles = b.buckets["learner-profile"]
    nc = f"po-leerling-{sum(1 for o in profiles if o['ncUserId'].startswith('po-leerling-')) + 1:03d}"
    parent_nc = f"po-ouder-{sum(1 for o in profiles if o['ncUserId'].startswith('po-ouder-')) + 1:03d}"
    address = {"street": "Wilgenlaan", "houseNumber": "41", "postalCode": "0431 RM", "city": "Zuiddrecht", "country": "NL"}
    guardian = b.add("learner-profile", {
        "ncUserId": parent_nc, "givenName": guardian_name, "familyName": family, "roles": ["parent"],
        "hasParentalAuthority": True, "address": address, "parentIds": [], "guardianRefs": [], "emergencyContacts": [],
        "lifecycle": "active",
    })
    school = next(p for p in pupils if p["class"] == group["name"])["profile"]["schoolId"]
    profile = b.add("learner-profile", {
        "ncUserId": nc, "givenName": given, "familyName": family, "birthDate": birth, "schoolId": school,
        "roles": ["learner"], "parentIds": [parent_nc], "guardianRefs": [guardian["uuid"]], "address": address,
        "emergencyContacts": [], "allergies": None, "medicalConditions": None,
        "beeldmateriaalConsent": {"website": True, "socialMedia": False, "schoolgids": True, "classPhoto": True, "video": False},
        "lifecycle": "active",
    })
    group["learnerIds"].append(nc)
    # A pupil since groep 1 who missed nothing in 2025-2026: every enrolled pupil has that year's summary.
    b.add("attendance-summary", {
        "learnerId": nc, "learnerRef": profile["uuid"], "schoolYear": YEAR,
        "absentDays": 0, "absentAuthorisedDays": 0, "absentUnauthorisedDays": 0, "lateCount": 0, "lateMinutes": 0,
        "updatedAt": stamp(LAST_DAY, 18, 0),
        "teacherIds": sorted(set(group["teacherIds"]) | {a["teacherId"] for a in group["teacherAssignments"]}),
    })
    b.add("enrolment", {
        "learnerId": nc, "learnerRef": profile["uuid"], "courseId": group["courseId"], "source": "admission",
        "cohortId": group["uuid"], "cohortName": group["name"], "lifecycle": "active",
        "inschrijvingDate": "2019-11-04", "volgnummer": int(nc[-3:]), "locationId": group["locationId"], "leerjaar": 7,
    })
    return nc, profile["uuid"]


# learner-list-and-page-follow-the-boards (board wilgenboom/LqList): groep 7 on Monday 5 October 2026. Per pupil:
# given name, family name, birth date, guardian's given name, the report the guardian made this morning (reason,
# reasonKind, when) and the teacher's roll-call mark (absenceReasonKind, minutes in class today).
GROUP7_TODAY = [
    ("Lina", "Kievitlaan", "2016-01-19", "Samira", ("Tandarts tot 11.30 uur", "medical-appointment", (7, 48)), ("appointment", 165)),
    ("Hamza", "Elzenhof", "2015-10-07", "Youssef", ("Hamza is ziek", "illness", (7, 55)), ("illness", 0)),
]

# Until what time of day a report of GROUP7_TODAY keeps the pupil away (the list's "Tandarts tot 11.30").
GROUP7_UNTIL = {"Lina": "11:30"}


def add_group7_today(b: Builder, pupils: list[dict], cohorts: dict) -> None:
    """Lina at the dentist until 11.30 and Hamza reported ill, so the list of groep 7 reads two absent today.

    Both are new pupils with a guardian who reported them this morning; Daan approved both reports.
    The register itself is still open (today-first-per-school-role: Today's board at 8.30 reads "Het
    register van vandaag is nog niet ingevuld" with two parent reports), so neither is marked yet.
    Each gets the summary of 2026-2027 with no absent day, as the recount leaves it before the mark. Added after
    every other object and with no random numbers, so no existing uuid moves.
    """
    group = cohorts["Groep 7"]
    teacher = TEACHERS["Groep 7"][0][0]
    for given, family, birth, guardian_name, (reason, kind, _at), _mark in GROUP7_TODAY:
        nc, ref = nearing_pupil(b, pupils, group, (given, family, birth, guardian_name))
        profile = next(o for o in b.buckets["learner-profile"] if o["uuid"] == ref)
        guardian = next(o for o in b.buckets["learner-profile"] if o["uuid"] == profile["guardianRefs"][0])
        report = b.add("excuse-request", {
            "learnerId": nc, "learnerRef": ref, "submittedBy": guardian["ncUserId"], "submittedByRef": guardian["uuid"],
            "dateFrom": STORY_TODAY.isoformat(), "dateTo": STORY_TODAY.isoformat(), "reason": reason, "reasonKind": kind,
            "submittedAuthLevel": "basic", "decidedBy": teacher, "decidedAt": stamp(STORY_TODAY, 8, 10),
            "decisionNote": None, "lifecycle": "approved",
            **({"untilTime": GROUP7_UNTIL[given]} if given in GROUP7_UNTIL else {}),
        })
        # today-first-per-school-role: the register of groep 7 is still open on Today's board (8.30, before
        # roll call), so the two reports wait in it unmarked; the list reads their state from the reports alone
        # (TodayState::of). No mark means the recount writes no absent day yet.
        b.add("attendance-summary", {
            "learnerId": nc, "learnerRef": ref, "schoolYear": STORY_YEAR,
            "absentDays": 0, "absentAuthorisedDays": 0, "absentUnauthorisedDays": 0,
            "lateCount": 0, "lateMinutes": 0, "updatedAt": stamp(STORY_TODAY, 8, 10), **window_fields(0.0),
            "teacherIds": sorted(set(group["teacherIds"]) | {a["teacherId"] for a in group["teacherAssignments"]}),
        })


# today-first-per-school-role (board wilgenboom/LqRoleB): the intern begeleider's First today reads "Het plan van
# Tess Bakker loopt vrijdag af zonder evaluatie". Tess is a new pupil of groep 5/6 with a guardian; her plan is
# active (no evaluation under way) and due for review on Friday 9 October 2026, within the rule's seven days.
TESS = ("Tess", "Bakker", "2016-03-14", "Ilse")
TESS_REVIEW = "2026-10-09"


def add_tess_plan(b: Builder, pupils: list[dict], cohorts: dict) -> dict:
    """Tess Bakker's active learning plan of groep 5/6 that ends on Friday without an evaluation.

    The plan is coordinated by the intern begeleider, so it is hers to read on Today (FollowUpFacts::planEnding).
    Added after every other object and with no random numbers, so no existing uuid moves.

    @spec openspec/changes/today-first-per-school-role/tasks.md#T6
    """
    group = cohorts["Groep 5/6"]
    nc, _ref = nearing_pupil(b, pupils, group, TESS)
    # nearing_pupil enrols in leerjaar 7 (groep 7's pupils); Tess is in groep 6 of the combination group.
    b.buckets["enrolment"][-1]["leerjaar"] = 6
    return b.add("learning-plan", {
        "learnerId": nc, "kind": "handelingsplan", "cohortId": group["uuid"], "coordinatorId": IB,
        "goals": [{"goalId": "lezen-avi-e5", "domain": "leren-en-ontwikkeling", "description": "Leest een AVI E5-tekst vloeiend voor."}],
        "supportMeasures": [{"measureId": "duolezen", "description": "Drie keer per week tien minuten duolezen met de onderwijsassistent.",
                             "responsibleId": "po-onderwijsassistent-01"}],
        "period": STORY_YEAR, "reviewCadenceMonths": 2, "nextReviewAt": TESS_REVIEW, "version": 1,
        "lifecycle": "active",
    })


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


MONTHS_NL = ["januari", "februari", "maart", "april", "mei", "juni", "juli", "augustus", "september", "oktober", "november", "december"]


def add_report_subject_grades(b: Builder) -> None:
    """Each pupil's latest published report card as one row per subject, as
    ReportSubjectGradeRows writes them on publish (school-portals-use-the-new-blocks):
    the subject's name, the grade, its place on the card, the caption
    ("Rapport 2 · juni 2026 · Groep 7") and the teacher's words. The cards are not changed."""
    names = {c["uuid"]: c["name"] for c in b.buckets["course"]}
    groups = {c["uuid"]: c["name"] for c in b.buckets["cohort"]}
    latest: dict[str, dict] = {}
    for card in b.buckets["report-card"]:
        if card.get("lifecycle") != "published-to-parents":
            continue
        ref = card["learnerRef"]
        if ref not in latest or card["composedAt"] > latest[ref]["composedAt"]:
            latest[ref] = card
    for ref, card in sorted(latest.items()):
        year, month = card["composedAt"][:4], int(card["composedAt"][5:7])
        caption = " · ".join(p for p in (card.get("periodName") or "", f"{MONTHS_NL[month - 1]} {year}", groups.get(card.get("cohortId"), "")) if p)
        position = 0
        for grade in card.get("subjectGrades") or []:
            name = names.get(grade.get("courseId"))
            if not name:
                continue
            b.add("report-subject-grade", {
                "learnerRef": ref, "learnerId": card["learnerId"], "reportCardId": card["uuid"], "subjectName": name,
                "periodAverage": grade.get("periodAverage"), "passed": grade.get("passed"), "position": position,
                "caption": caption, "mentorComment": card.get("mentorComment"),
            })
            position += 1


# The slot states that mean a child has a conversation time (ConferenceInvitations::TIME_TAKEN).
TIME_TAKEN = ("booked", "acknowledged", "proposed", "confirmed", "completed")


def add_conference_invitations(b: Builder) -> None:
    """One invitation per invited child per round, as ConferenceInvitations keeps
    them (guardian-tasks-per-child-and-self-assessment): booked once the child
    has a time in the round, open while the round is open for booking, and no
    row at all for a round that is neither. Vera has a time in groep 7's round,
    so her row is booked; Sami's in groep 4's round is open."""
    for round_ in b.buckets["conference-round"]:
        taken = {s["learnerRef"] for s in b.buckets["conference-slot"]
                 if s["conferenceRoundId"] == round_["uuid"] and s.get("learnerRef") and s.get("lifecycle") in TIME_TAKEN}
        for ref in dict.fromkeys(round_.get("invitedLearnerRefs") or []):
            status = "booked" if ref in taken else ("open" if round_.get("lifecycle") == "booking-open" else "closed")
            if status == "closed":
                continue
            row = {"conferenceRoundId": round_["uuid"], "learnerRef": ref, "roundName": round_["name"],
                   "bookingClosesAt": round_["bookingClosesAt"]}
            if round_.get("bookingMode") in ("direct", "preference"):
                row["bookingMode"] = round_["bookingMode"]
            row["status"] = status
            row["tenant_id"] = round_.get("tenant_id", TENANT)
            b.add("conference-invitation", row)


# Leave requests that wait for the directeur or teamleider (leave-requests-decided-by-the-school): (class,
# skip ncUserIds, kind, first day, last day, reason, school days, decide by). The school days and the deadline are
# what LeaveRequestSchoolDaysStamp writes on a live save; the families are the set's own, standing in for the
# board's El Idrissi and Jansen.
LEAVE_REQUESTS = [
    ("Groep 7", set(), "wedding", "2026-10-29", "2026-10-30", "Bruiloft in de familie, in Rabat.", 2, "2026-10-07"),
    ("Groep 4", set(), "family-circumstance", "2026-11-13", "2026-11-13", "Vijftigjarig huwelijk van opa en oma.", 1, "2026-10-09"),
]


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


def add_detail_records(b: Builder, pupils: list[dict], subject_courses: dict) -> None:
    """One record for each detail page the boards draw and the set had nothing
    for (exset-po-records-for-detail-boards): an aanmelding for groep 1 in the
    open round for 2026-2027, the verkeersdiploma of a groep 8 pupil, a rekenen
    item in its bank, a peer review between two groep 7 pupils on the first
    homework, and the e-learning lesson on fractions, delivered as cmi5."""
    # Draft: a primary school publishes no programme on its portal (PortalPublicIndex lists published ones).
    programme = b.add("programme", {
        "name": "Basisonderwijs De Wilgenboom", "level": "po", "lifecycle": "draft",
    })
    round_ = b.add("admissions-round", {
        "name": "Aanmelding groep 1, 2026-2027", "kind": "generic", "programmeId": programme["uuid"], "level": "po",
        "academicYear": "2026-2027", "applicationDeadline": "2026-11-30", "mandatoryIntake": True, "capacity": 30,
        "lifecycle": "open",
    })
    b.add("admission", {
        "admissionsRoundId": round_["uuid"], "programmeId": programme["uuid"],
        "applicantGivenName": "Noah", "applicantFamilyName": "Verhoeven", "applicantBirthDate": "2022-11-03",
        "priorSchool": "Kinderopvang De Speeltuin", "guardianId": "po-ouder-901", "guardianGivenName": "Lotte",
        "guardianFamilyName": "Verhoeven", "submittedAuthLevel": "substantial",
        "submittedAt": "2026-09-15T10:12:00+02:00", "intakeScheduledAt": "2026-10-28T14:00:00+01:00",
        "lifecycle": "intake-scheduled",
    })
    groep8 = sorted((p for p in pupils if p["class"] == "Groep 8"), key=lambda p: p["nc"])[0]
    b.add("credential", {
        "learnerId": groep8["profile"]["uuid"], "learnerUserId": groep8["nc"], "kind": "certificate",
        "issuedAt": "2026-04-09T11:00:00+02:00", "issuerDid": "did:web:wilgenboom.zuiddrecht.example",
        "signature": "eyJhbGciOiJSUzI1NiJ9.ZGVtby12ZXJrZWVyc2RpcGxvbWE.demo-signature-not-verifiable",
        "openbadges3Payload": {
            "@context": ["https://www.w3.org/ns/credentials/v2", "https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json"],
            "type": ["VerifiableCredential", "OpenBadgeCredential"],
            "name": "Verkeersdiploma",
            "credentialSubject": {"achievement": {"name": "Verkeersdiploma", "description": "Theorie en praktijk van het verkeersexamen gehaald."}},
        },
        "issuedBy": "po-leerkracht-08", "source": "manual", "lifecycle": "issued",
    })
    bank = b.add("item-bank", {
        "name": "Rekenen groep 7: breuken", "subject": "Rekenen", "lifecycle": "published",
    })
    item = b.add("item", {
        "itemBankId": bank["uuid"], "title": "Breuken optellen",
        "interactionType": "choice",
        "qtiBody": (
            '<assessmentItem xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1" identifier="breuken-optellen" '
            'title="Breuken optellen" adaptive="false" timeDependent="false"><itemBody>'
            '<choiceInteraction responseIdentifier="RESPONSE" maxChoices="1"><prompt>Hoeveel is 1/4 + 1/2?</prompt>'
            '<simpleChoice identifier="A">2/6</simpleChoice><simpleChoice identifier="B">3/4</simpleChoice>'
            '<simpleChoice identifier="C">1/8</simpleChoice></choiceInteraction></itemBody></assessmentItem>'
        ),
        "correctResponse": {"identifier": "B"}, "maxScore": 1, "difficulty": 0.4, "subjectTags": ["breuken"],
        "lifecycle": "published",
    })
    bank["itemIds"] = [item["uuid"]]
    groep7 = {p["profile"]["uuid"]: p for p in pupils if p["class"] == "Groep 7"}
    assignment = next(a for a in b.buckets["assignment"]
                      if any(r in groep7 for r in a.get("learnerRefs", [])) and a["title"] == HOMEWORK[0][1])
    handed = [s for s in b.buckets["submission"] if s["assignmentId"] == assignment["uuid"]]
    reviewed, reviewer = handed[0], groep7[handed[1]["learnerRef"]]
    b.add("peer-review", {
        "assignmentId": assignment["uuid"], "submissionId": reviewed["uuid"], "reviewerId": reviewer["nc"],
        "totalScore": 8, "comments": "Netjes uitgewerkt. Bij opgave 4 mist de tussenstap.", "lifecycle": "submitted",
    })
    b.add("lesson", {
        "courseId": subject_courses["PO-REK"]["uuid"], "name": "Breuken: e-learning", "order": 1,
        "contentType": "cmi5", "contentRef": "https://leren.wilgenboom.zuiddrecht.example/cmi5/breuken/launch",
        "durationMinutes": 30, "lifecycle": "published",
    })


def render(data: dict) -> str:
    """Pretty JSON with one compact object per line in each seed bucket.

    Thousands of objects pretty-printed field by field made a 115,000-line file
    nobody could review; one object per line keeps a diff to the objects that
    changed and halves the size. Still strict JSON.
    """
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
            print(f"{OUT} is out of date; run python3 scripts/example-sets/po.py", file=sys.stderr)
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
