#!/usr/bin/env python3
# SPDX-License-Identifier: EUPL-1.2
# Copyright (C) 2026 Conduction B.V.
"""Build lib/Settings/profiles/training.json, the training institute example set.

One fictional training institute, the Warmtepompacademie (a trade academy for
installers, "De Warmtepompacademie" on its site) in the fictional town of
Zuiddrecht, through one complete year (2025-2026): one
location, a public catalogue of fourteen courses with prices and editions,
a leadership programme with an intake and a waiting list, 150 participants
sent by six client companies or enrolled on their own, trainers who teach the
editions, a morning and an afternoon session per training day with every
participant marked present or not, knowledge tests with resits, signed
attestations, certificates with their expiry and renewal, course evaluations
per quarter with the quality scores and improvement actions they led to, and
the course package imports and exports the institute ran. On top of that year sits
the story of the portal designs (add_story): Jansen Installatietechniek BV and its
four installers in week 41 of 2026.

WHY A SCRIPT. The set is several thousand objects that must agree with each
other: a participant who misses a morning of a certificate course is rebooked
into a later edition that still has room, is marked by the trainer who teaches
that edition, only gets a certificate after the edition that they attended in
full and whose test they passed, and is only invited to evaluate what they
followed. Hand-editing that is how sets drift. The script is deterministic
(fixed seed), so running it again produces the same file byte for byte, and a
reviewer reads the rules here rather than megabytes of JSON.

THE CONTRACT. openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md. Every rule is
checked by tests/Unit/Settings/ExampleSetDescriptorContractTest.php; the story
is checked by tests/Unit/Settings/TrainingExampleSetTest.php. Run both after
regenerating.

WHAT IS LEFT OUT, ON PURPOSE.
- DataExchangeJob: decision D7 moves data exchange to integriq.
- Order, OrderLine, PaymentTransaction and Entitlement: decision D19 retires the
  first three; an Entitlement needs an OrderLine. Prices live on FeeItem, which
  D19 keeps.
- AVG as a Regulation row: learniq_register.json seeds it, and a second row
  with the same code would be a duplicate. The other regulations are rows here
  since decision D29 let the contract take a Regulation's slug from the object.
- Guardians: participants are adults.

Usage:
    python3 scripts/example-sets/training.py            write the file
    python3 scripts/example-sets/training.py --check    exit 1 when the file on disk differs

Nothing here is real: no real institute, company, person, address or code. The
town Zuiddrecht and every company named after it are invented, postcodes start with
0 (never issued), web addresses end in .example (reserved), IP addresses come
from the documentation ranges, and signatures read "voorbeeld" and verify
nothing. A private training institute has no DUO BRIN; School.brin is required,
so the set uses 00X6, which ends in a digit and is never assigned.
"""

from __future__ import annotations

import datetime as dt
import random
import sys
from dataclasses import dataclass
from xml.sax.saxutils import escape
from zoneinfo import ZoneInfo

from example_set import Builder, Script, SetIdentity, file_of, main, stamp_group_labels

AMS = ZoneInfo("Europe/Amsterdam")
SET = "training"
SET_NUMBER = "06"
YEAR = "2025-2026"
FIRST_DAY = dt.date(2025, 8, 18)
LAST_DAY = dt.date(2026, 7, 10)
FIRST_TRAINING_DAY = dt.date(2025, 9, 1)
LAST_TRAINING_DAY = dt.date(2026, 7, 3)
# The DID agrees with scripts/example-sets/corporate.py, where the same academy is an outside provider.
INSTITUTE = "Warmtepompacademie"
TOWN = "Zuiddrecht"
DOMAIN = "warmtepompacademie.example"
ISSUER_DID = f"did:web:{DOMAIN}"
PLANNER = "training-planner-01"
QUALITY = "training-kwaliteit-01"

# Schema number (the TTTT group of the uuid) per bucket, in load order.
# Parents come before children; removal runs in reverse.
SCHEMAS = [
    "school",
    "vestiging",
    "room",
    "course",
    "lesson",
    "course-package-import-report",
    "programme",
    "fee-item",
    "item-bank",
    "item",
    "staff",
    "learner-profile",
    "cohort",
    "enrolment",
    "admissions-round",
    "admission",
    "subjectteacherassignment",
    "session",
    "exam",
    "assessment-result",
    "excuse-request",
    "attendance-record",
    "attestation",
    "credential",
    "evaluation-campaign",
    "evaluation-invitation",
    "course-evaluation-response",
    "course-quality-score",
    "improvement-action",
    # Appended, not inserted: a uuid encodes its schema's position in this list, so
    # inserting a schema would move every later uuid and a re-load would duplicate
    # the set on an install that already has it (example-set-regulation-rows).
    "regulation",
    # The client company and its bookings (employer-portal-audience).
    "client-organisation",
    "course-booking",
    # The exam registration list of the F-gassen day (exam-registration-and-certificate-issue).
    "exam-registration",
    # The academy's messages about Linda's enrolments (notices-name-their-sender-and-link-their-action T3).
    "course-notice",
]
IDENTITY = SetIdentity(SET, SET_NUMBER, SCHEMAS)

CLOSED = [
    ("Kerstsluiting", dt.date(2025, 12, 22), dt.date(2026, 1, 2)),
    ("Goede Vrijdag", dt.date(2026, 4, 3), dt.date(2026, 4, 3)),
    ("Tweede Paasdag", dt.date(2026, 4, 6), dt.date(2026, 4, 6)),
    ("Koningsdag", dt.date(2026, 4, 27), dt.date(2026, 4, 27)),
    ("Bevrijdingsdag", dt.date(2026, 5, 5), dt.date(2026, 5, 5)),
    ("Hemelvaart en brugdag", dt.date(2026, 5, 14), dt.date(2026, 5, 15)),
    ("Tweede Pinksterdag", dt.date(2026, 5, 25), dt.date(2026, 5, 25)),
]
CLOSED_DAYS = set()
for _name, _start, _end in CLOSED:
    _d = _start
    while _d <= _end:
        CLOSED_DAYS.add(_d)
        _d += dt.timedelta(days=1)

WEEKDAYS = ["monday", "tuesday", "wednesday", "thursday", "friday"]
MAAND = ["januari", "februari", "maart", "april", "mei", "juni", "juli", "augustus", "september", "oktober", "november", "december"]
# A training day has a morning and an afternoon session; an online half day is a little shorter.
SLOTS = {"ochtend": ((9, 0), (12, 30)), "middag": ((13, 15), (16, 30))}
ONLINE_SLOTS = {"ochtend": ((9, 30), (12, 30)), "middag": ((13, 30), (16, 30))}
QUARTERS = [
    ("Kwartaal 1", dt.date(2025, 9, 1), dt.date(2025, 11, 30)),
    ("Kwartaal 2", dt.date(2025, 12, 1), dt.date(2026, 2, 28)),
    ("Kwartaal 3", dt.date(2026, 3, 1), dt.date(2026, 5, 31)),
    ("Kwartaal 4", dt.date(2026, 6, 1), LAST_DAY),
]

ADULT_M = ["Mark", "Peter", "Jeroen", "Bas", "Martijn", "Erik", "Rick", "Dennis", "Tarik", "Hasan", "Joost", "Wouter", "Sander",
           "Niels", "Arjen", "Pieter", "Kevin", "Mohamed", "Stefan", "Frank", "Johan", "Thijs", "Daan", "Lars", "Tim", "Youssef",
           "Emre", "Bart", "Koen", "Ramon", "Vincent", "Jasper", "Marco", "Robin", "Gerrit", "Hamza"]
ADULT_F = ["Linda", "Sanne", "Esther", "Marloes", "Anouk", "Kim", "Iris", "Fatima", "Laura", "Nicole", "Petra", "Judith", "Ingrid",
           "Samira", "Eline", "Mirjam", "Chantal", "Naima", "Lisa", "Femke", "Anna", "Eva", "Julia", "Sophie", "Merel", "Yvonne",
           "Monique", "Hatice", "Priya", "Dewi", "Lotte", "Nadia", "Karin", "Wendy", "Joyce", "Ilse"]
SURNAME_HEAD = ["Kompas", "Baken", "Getij", "Roer", "Boei", "Zeil", "Anker", "Kaap", "Sluis", "Golf", "Mast", "Steiger", "Vlot", "Kade",
                "Haven", "Wadden", "Kiel", "Luik", "Tros", "Meerpaal"]
SURNAME_TAIL = ["hoven", "stede", "werf", "kamp", "horst", "brink", "hout", "gaard", "rade", "velde", "weerd", "lanen"]

ROOMS = {
    "noord": {"name": "Trainingsruimte Noord", "code": "HK-N1", "capacity": 16, "kind": "classroom",
              "facilities": ["beamer", "whiteboard"], "buildingCode": "00X600", "floor": "1"},
    "zuid": {"name": "Trainingsruimte Zuid", "code": "HK-Z1", "capacity": 16, "kind": "classroom",
             "facilities": ["beamer", "whiteboard", "flip-over"], "buildingCode": "00X600", "floor": "1"},
    "kaap": {"name": "Vergaderzaal De Kaap", "code": "HK-K2", "capacity": 14, "kind": "classroom",
             "facilities": ["beamer", "flip-over", "gespreksruimte voor rollenspel"], "buildingCode": "00X600", "floor": "2"},
    "computer": {"name": "Computerlokaal", "code": "HK-C0", "capacity": 12, "kind": "lab",
                 "facilities": ["laptops", "beamer"], "buildingCode": "00X600", "floor": "0"},
    "oefenhal": {"name": "Oefenhal", "code": "HK-OEF", "capacity": 20, "kind": "other",
                 "facilities": ["brandoefenopstelling", "reanimatiepoppen", "AED-trainer"], "buildingCode": "00X600", "floor": "0"},
    "parcours": {"name": "Heftruckparcours", "code": "HK-HEF", "capacity": 8, "kind": "other",
                 "facilities": ["twee heftrucks", "stellingen", "hellingbaan"], "buildingCode": "00X600", "floor": "0"},
    "online": {"name": "Online klaslokaal", "code": "HK-ONLINE", "capacity": 30, "kind": "online",
               "facilities": ["videobellen", "gedeeld whiteboard"], "buildingCode": None, "floor": None},
}

TRAINERS = {
    "training-trainer-01": ["instructeur bedrijfshulpverlening", "reanimatie-instructeur"],
    "training-trainer-02": ["instructeur bedrijfshulpverlening", "hogere veiligheidskundige"],
    "training-trainer-03": ["docent VCA", "middelbare veiligheidskundige"],
    "training-trainer-04": ["instructeur interne transportmiddelen"],
    "training-trainer-05": ["trainer leiderschap", "registercoach"],
    "training-trainer-06": ["trainer communicatie en gesprekstechniek"],
    "training-trainer-07": ["trainer projectmatig werken"],
    "training-trainer-08": ["privacyjurist", "trainer informatiebeveiliging"],
    "training-trainer-09": ["trainer kantoorsoftware"],
}

# The public catalogue. `half` is the dagdeel of a half-day course; `spacing`
# is how the days of one edition follow each other; `start` the preferred
# weekday (0 = Monday); `full` whether a certificate needs every session.
COURSES = [
    {"key": "BHV-B", "name": "BHV basis", "days": 2, "half": None, "spacing": "consecutive", "start": 1,
     "trainers": ["training-trainer-01", "training-trainer-02"], "room": "oefenhal", "max": 12, "full": True,
     "regulation": "ARBOWET-BHV", "credential": "certificate", "validity": 12, "exam": "bhv", "price": 395, "mandatory": True,
     "renewal": "BHV-H", "tags": ["veiligheid", "bedrijfshulpverlening"],
     "months": [(2025, 9), (2025, 10), (2025, 11), (2026, 1), (2026, 3), (2026, 5)],
     "description": "Twee dagen bedrijfshulpverlening: brand bestrijden, ontruimen, eerste hulp en reanimeren met een AED. Afsluiting met een kennistoets.",
     "lessons": [
         ("Voorbereiding: brand en ontruiming", None, 60, "Lees vooraf de basis van brandpreventie en het ontruimingsplan van je eigen werkplek."),
         ("Dag 1: brand en ontruiming", 1, 390, "Brandklassen, kleine blusmiddelen, alarmeren en een ontruiming oefenen in de oefenhal."),
         ("Dag 2: eerste hulp en reanimatie", 2, 390, "Levensreddende handelingen, reanimatie met een AED en eerste hulp bij veelvoorkomend letsel."),
         ("Afsluiting en verklaring", 2, 30, "Kennistoets, nabespreking en je verklaring dat je de training hebt gevolgd en begrepen."),
     ]},
    {"key": "BHV-H", "name": "BHV herhaling", "days": 1, "half": None, "spacing": "consecutive", "start": 3,
     "trainers": ["training-trainer-01", "training-trainer-02"], "room": "oefenhal", "max": 12, "full": True,
     "regulation": "ARBOWET-BHV", "credential": "certificate", "validity": 12, "exam": "bhv-herhaling", "price": 225, "mandatory": True,
     "renewal": "BHV-H", "tags": ["veiligheid", "bedrijfshulpverlening", "herhaling"],
     "months": [(2025, 9), (2025, 11), (2026, 2), (2026, 4), (2026, 6)],
     "description": "Een dag om je BHV-certificaat te verlengen: de praktijk van brand, ontruiming en reanimatie opnieuw geoefend.",
     "lessons": [
         ("Herhaling brand en ontruiming", 1, 180, "Blussen met kleine blusmiddelen en een ontruiming met een onverwacht scenario."),
         ("Herhaling eerste hulp en reanimatie", 1, 180, "Reanimeren met een AED en eerste hulp in drie praktijkscenario's."),
         ("Afsluiting en verklaring", 1, 30, "Kennistoets en je verklaring dat je de herhaling hebt gevolgd en begrepen."),
     ]},
    {"key": "VCA-B", "name": "VCA basis", "days": 1, "half": None, "spacing": "consecutive", "start": 0,
     "trainers": ["training-trainer-03"], "room": "noord", "max": 12, "full": True,
     "regulation": "VCA", "credential": "certificate", "validity": 120, "exam": "vca", "price": 275, "mandatory": True,
     "renewal": None, "tags": ["veiligheid", "vca"],
     "months": [(2025, 9), (2025, 11), (2026, 1), (2026, 3), (2026, 6)],
     "description": "Een dag veilig werken voor operationele medewerkers: risico's herkennen, persoonlijke beschermingsmiddelen en melden, met een kennistoets.",
     "lessons": [
         ("Risico's herkennen en de LMRA", 1, 180, "Wetgeving in het kort, de laatste minuut risicoanalyse en veilig gedrag op de werkplek."),
         ("Gevaarlijke stoffen, gereedschap en werken op hoogte", 1, 150, "Pictogrammen, het veiligheidsinformatieblad, valgevaar en elektrisch gereedschap."),
         ("Afsluiting en verklaring", 1, 45, "Kennistoets van twintig vragen en je verklaring van deelname."),
     ]},
    {"key": "HEF", "name": "Heftruckchauffeur", "days": 2, "half": None, "spacing": "consecutive", "start": 0,
     "trainers": ["training-trainer-04"], "room": "parcours", "max": 6, "full": True,
     "regulation": "ARBOBESLUIT-HEFTRUCK", "credential": "certificate", "validity": 60, "exam": "heftruck", "price": 595, "mandatory": True,
     "renewal": None, "tags": ["veiligheid", "intern transport"],
     "months": [(2025, 10), (2026, 1), (2026, 4), (2026, 6)],
     "description": "Twee dagen veilig werken met de heftruck: dagelijkse controle, het lastdiagram en veel rijtijd op het parcours.",
     "lessons": [
         ("Dag 1: de heftruck en het lastdiagram", 1, 390, "Dagelijkse controle, stabiliteit, het lastzwaartepunt en de eerste rijoefeningen."),
         ("Dag 2: rijden met last", 2, 360, "Stapelen in stellingen, rijden op de hellingbaan en veilig parkeren."),
         ("Afsluiting en verklaring", 2, 30, "Kennistoets en je verklaring van deelname."),
     ]},
    {"key": "PREV", "name": "Preventiemedewerker", "days": 2, "half": None, "spacing": "weekly", "start": 2,
     "trainers": ["training-trainer-02"], "room": "zuid", "max": 12, "full": True,
     "regulation": "ARBOWET-PREVENTIE", "credential": "certificate", "validity": None, "exam": None, "price": 545, "mandatory": False,
     "renewal": None, "tags": ["veiligheid", "arbo"],
     "months": [(2025, 10), (2026, 3)],
     "description": "Twee dagen, een week uit elkaar, voor wie de risico-inventarisatie van het eigen bedrijf gaat bijhouden.",
     "lessons": [
         ("Dag 1: de risico-inventarisatie en evaluatie", 1, 390, "De taken van de preventiemedewerker en een RI&E van je eigen werkplek."),
         ("Dag 2: het plan van aanpak", 2, 360, "Maatregelen kiezen, het plan van aanpak bijhouden en samenwerken met de arbodienst."),
         ("Afsluiting en verklaring", 2, 30, "Presentatie van je eigen plan van aanpak en je verklaring van deelname."),
     ]},
    {"key": "AVG", "name": "AVG in de praktijk", "days": 1, "half": "ochtend", "spacing": "consecutive", "start": 3,
     "trainers": ["training-trainer-08"], "room": "online", "max": 16, "full": True,
     "regulation": "AVG", "credential": "badge", "validity": 24, "exam": None, "price": 145, "mandatory": True,
     "renewal": "AVG", "tags": ["privacy", "online"],
     "months": [(2025, 9), (2025, 12), (2026, 2), (2026, 5)],
     "description": "Een online ochtend over persoonsgegevens in je dagelijkse werk: wat mag, wat niet, en wat je doet bij een datalek.",
     "lessons": [
         ("Persoonsgegevens in je werk", 1, 120, "Grondslagen, bewaartermijnen en delen met anderen, aan de hand van voorbeelden uit je sector."),
         ("Afsluiting en verklaring", 1, 30, "Wat je doet bij een datalek en je verklaring dat je de training hebt gevolgd."),
     ]},
    {"key": "NIS2", "name": "Informatiebeveiliging voor medewerkers", "days": 1, "half": "middag", "spacing": "consecutive", "start": 3,
     "trainers": ["training-trainer-08"], "room": "online", "max": 16, "full": True,
     "regulation": "NIS2", "credential": "badge", "validity": 12, "exam": None, "price": 145, "mandatory": True,
     "renewal": "NIS2", "tags": ["informatiebeveiliging", "online"],
     "months": [(2025, 10), (2026, 1), (2026, 4)],
     "description": "Een online middag over phishing, sterke wachtwoorden en het melden van incidenten.",
     "lessons": [
         ("Phishing, wachtwoorden en incidenten", 1, 150, "Echte en nagemaakte berichten herkennen, een wachtwoordmanager gebruiken en incidenten melden."),
         ("Afsluiting en verklaring", 1, 30, "Je verklaring dat je de training hebt gevolgd en begrepen."),
     ]},
    {"key": "LG-B", "name": "Leidinggeven basis", "days": 3, "half": None, "spacing": "fortnight", "start": 1,
     "trainers": ["training-trainer-05"], "room": "kaap", "max": 12, "full": False, "min_ratio": 0.6,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": None, "mandatory": False,
     "renewal": None, "tags": ["leiderschap", "leergang"], "months": [],
     "description": "Module 1 van de leergang Leidinggeven: je rol als leidinggevende, doelen stellen en feedback geven.",
     "lessons": [
         ("Je rol als leidinggevende", 1, 390, "Van collega naar leidinggevende: verwachtingen, grenzen en je eigen stijl."),
         ("Doelen stellen en bijsturen", 2, 390, "Heldere afspraken maken en bijsturen zonder het werk over te nemen."),
         ("Feedback geven en ontvangen", 3, 390, "Feedback die aankomt, geoefend met een trainingsacteur."),
     ]},
    {"key": "LG-C", "name": "Coachend leidinggeven", "days": 2, "half": None, "spacing": "fortnight", "start": 1,
     "trainers": ["training-trainer-05"], "room": "kaap", "max": 12, "full": False, "min_ratio": 0.6,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": None, "mandatory": False,
     "renewal": None, "tags": ["leiderschap", "leergang"], "months": [],
     "description": "Module 2 van de leergang Leidinggeven: coachende gesprekken voeren en je team laten groeien.",
     "lessons": [
         ("Coachende gesprekken", 1, 390, "Vragen stellen in plaats van oplossingen geven, met oefengesprekken in drietallen."),
         ("Je team laten groeien", 2, 390, "Ontwikkelgesprekken voeren en taken delegeren."),
     ]},
    {"key": "GESP", "name": "Lastige gesprekken voeren", "days": 1, "half": None, "spacing": "consecutive", "start": 2,
     "trainers": ["training-trainer-06"], "room": "kaap", "max": 10, "full": False,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": 395, "mandatory": False,
     "renewal": None, "tags": ["communicatie", "leergang"],
     "months": [(2025, 11), (2026, 4)],
     "description": "Een dag slecht nieuws brengen, grenzen stellen en omgaan met weerstand, geoefend met een trainingsacteur.",
     "lessons": [
         ("Slecht nieuws en weerstand", 1, 390, "Het slechtnieuwsgesprek in drie stappen en wat je doet als de ander boos wordt."),
     ]},
    {"key": "PROJ", "name": "Projectmatig werken", "days": 2, "half": None, "spacing": "weekly", "start": 2,
     "trainers": ["training-trainer-07"], "room": "zuid", "max": 10, "full": False,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": 695, "mandatory": False,
     "renewal": None, "tags": ["projectmanagement"],
     "months": [(2025, 10), (2026, 3)],
     "description": "Twee dagen, een week uit elkaar: een project opzetten, plannen, bewaken en afsluiten met je eigen project als casus.",
     "lessons": [
         ("Dag 1: een project opzetten", 1, 390, "Opdracht, resultaat, fasen en de projectomgeving in kaart."),
         ("Dag 2: plannen, bewaken en afsluiten", 2, 390, "Planning, risico's, voortgang rapporteren en goed afsluiten."),
     ]},
    {"key": "SPR", "name": "Werken met spreadsheets, gevorderd", "days": 1, "half": None, "spacing": "consecutive", "start": 4,
     "trainers": ["training-trainer-09"], "room": "computer", "max": 10, "full": False,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": 325, "mandatory": False,
     "renewal": None, "tags": ["kantoorsoftware"],
     "months": [(2025, 9), (2026, 1), (2026, 5)],
     "description": "Een dag formules, draaitabellen en grafieken voor wie al dagelijks met spreadsheets werkt.",
     "lessons": [
         ("Formules en verwijzingen", 1, 120, "Zoekfuncties, geneste formules en absolute en relatieve verwijzingen."),
         ("Draaitabellen", 1, 120, "Gegevens samenvatten en filteren met draaitabellen."),
         ("Grafieken en voorwaardelijke opmaak", 1, 90, "De juiste grafiek kiezen en afwijkingen laten opvallen."),
         ("Afsluiting en eigen casus", 1, 60, "Een spreadsheet uit je eigen werk verbeteren met wat je vandaag leerde."),
     ]},
    {"key": "PLAN", "name": "Effectief plannen en prioriteren", "days": 1, "half": None, "spacing": "consecutive", "start": 4,
     "trainers": ["training-trainer-07"], "room": "zuid", "max": 12, "full": False,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": 345, "mandatory": False,
     "renewal": None, "tags": ["persoonlijke effectiviteit"],
     "months": [(2025, 11), (2026, 5)],
     "description": "Een dag grip op je werkweek: prioriteren, plannen in blokken en nee zeggen zonder schuldgevoel.",
     "lessons": [
         ("Prioriteren op urgent en belangrijk", 1, 180, "Je takenlijst ordenen en bewust kiezen wat vandaag niet gebeurt."),
         ("Plannen in blokken", 1, 150, "Focusblokken, buffertijd en afspraken met jezelf."),
         ("Afsluiting: je eigen weekplanning", 1, 60, "Je eigen weekplanning voor de komende maand."),
     ]},
    {"key": "PRES", "name": "Presenteren met impact", "days": 1, "half": None, "spacing": "consecutive", "start": 2,
     "trainers": ["training-trainer-06"], "room": "kaap", "max": 8, "full": False,
     "regulation": None, "credential": "badge", "validity": None, "exam": None, "price": 425, "mandatory": False,
     "renewal": None, "tags": ["communicatie"],
     "months": [(2025, 12), (2026, 6)],
     "description": "Een dag presenteren voor een kleine groep, met video-opnames en persoonlijke feedback.",
     "lessons": [
         ("Opbouw en boodschap", 1, 180, "Een presentatie opbouwen rond een boodschap die blijft hangen."),
         ("Oefenen met video", 1, 180, "Twee keer presenteren op video, met feedback van de groep en de trainer."),
     ]},
]
BY_KEY = {c["key"]: c for c in COURSES}

PROGRAMME = {
    "name": "Leergang Leidinggeven", "code": "LG", "price": 2950,
    "modules": [("LG-B", 3), ("LG-C", 2), ("GESP", 1)],
    "trainer": {"LG-B": "training-trainer-05", "LG-C": "training-trainer-05", "GESP": "training-trainer-06"},
    "starts": [dt.date(2025, 9, 9), dt.date(2026, 2, 10)],
    "description": "Zes dagen in drie modules, om de twee weken, voor nieuwe en aankomende leidinggevenden. Toelating na een intakegesprek.",
}

# Client companies: name, employees, units, contact person, and how many
# enrolments per course they buy. Private individuals come last.
CLIENTS = [
    ("Bouwbedrijf Zuiddrecht B.V.", 30, ["Uitvoering", "Werkvoorbereiding", "Kantoor"], ("Marloes", "Kadestede"),
     {"VCA-B": 20, "BHV-B": 12, "BHV-H": 8, "HEF": 6, "PREV": 4, "LG": 2, "PLAN": 2}),
    ("Voorbeeld Logistiek Zuiddrecht B.V.", 28, ["Magazijn", "Transport", "Planning"], ("Hasan", "Roerbrink"),
     {"HEF": 12, "VCA-B": 14, "BHV-B": 10, "BHV-H": 8, "PREV": 4, "LG": 3, "PLAN": 4, "SPR": 4}),
    ("Zorggroep Zuiddrecht", 30, ["Locatie De Veenhoeve", "Thuiszorg", "Facilitair"], ("Esther", "Baakhoven"),
     {"AVG": 22, "BHV-B": 14, "BHV-H": 14, "NIS2": 10, "GESP": 8, "LG": 5, "PRES": 2}),
    ("Gemeente Zuiddrecht", 24, ["Publiekszaken", "Ruimte", "Bedrijfsvoering"], ("Pieter", "Getijwerf"),
     {"NIS2": 18, "AVG": 16, "PROJ": 8, "SPR": 8, "BHV-H": 8, "LG": 6, "BHV-B": 6, "PRES": 4, "PLAN": 4}),
    ("Installatietechniek Zuiddrecht B.V.", 16, ["Montage", "Service"], ("Kim", "Ankerhorst"),
     {"VCA-B": 16, "BHV-B": 6, "BHV-H": 6, "PREV": 4, "HEF": 2, "LG": 2}),
    ("Stichting Welzijn Zuiddrecht", 12, ["Buurtwerk", "Jongerenwerk"], ("Naima", "Sluisgaard"),
     {"AVG": 12, "GESP": 6, "BHV-B": 6, "BHV-H": 6, "NIS2": 6, "PLAN": 4, "PRES": 2, "LG": 2}),
    (None, 10, [], None,
     {"SPR": 8, "PROJ": 6, "PLAN": 4, "PRES": 4, "LG": 4, "PREV": 2, "GESP": 2}),
]
PRIOR_EDUCATION = ["mbo 4 Logistiek", "hbo Bedrijfskunde", "hbo Verpleegkunde", "mbo 4 Bouwkunde", "wo Bestuurskunde",
                   "hbo Social Work", "mbo 4 Installatietechniek", "hbo Communicatie"]

# Knowledge test items: (question, [options A, B, C], correct letter).
ITEMS = {
    "bhv": ("BHV kennistoets", "Bedrijfshulpverlening", [
        ("Wat is bij een brand de eerste handeling van een BHV'er?", ["Zelf blussen", "Alarm slaan en de brand melden", "De ramen openen"], "B"),
        ("Welk blusmiddel gebruik je niet bij een elektrische installatie onder spanning?", ["CO2-blusser", "Water", "Poederblusser"], "B"),
        ("Welk nummer bel je bij een levensbedreigende situatie?", ["112", "911", "999"], "A"),
        ("Hoe controleer je of een slachtoffer normaal ademt?", ["Kijken, luisteren en voelen, maximaal tien seconden", "De pols voelen", "Het slachtoffer rechtop zetten"], "A"),
        ("Wat is de verhouding borstcompressies en beademingen bij een volwassene?", ["15 om 2", "30 om 2", "5 om 1"], "B"),
        ("Wanneer sluit je een AED aan?", ["Alleen als het slachtoffer nog ademt", "Zodra het slachtoffer niet reageert en niet normaal ademt", "Pas na tien minuten reanimeren"], "B"),
        ("Gebruik je bij een ontruiming de lift?", ["Nee, nooit", "Alleen voor bezoekers", "Als de trap vol is"], "A"),
        ("Waar verzamelen medewerkers zich na een ontruiming?", ["Bij de hoofdingang", "Op de afgesproken verzamelplaats", "In de kantine"], "B"),
        ("Hoe koel je een brandwond?", ["Tien minuten met lauw, zacht stromend water", "Met ijs", "Met zalf"], "A"),
        ("Voor wie is de stabiele zijligging bedoeld?", ["Een slachtoffer dat niet ademt", "Een bewusteloos slachtoffer dat normaal ademt", "Een slachtoffer met een gebroken been"], "B"),
        ("Wie geeft tijdens een incident leiding aan de BHV-organisatie?", ["De hoofd-BHV'er", "De directeur", "De eerste medewerker die het ziet"], "A"),
        ("De kleding van een collega vat vlam. Wat doe je?", ["Naar water laten rennen", "Laten stoppen, liggen en rollen, of afdekken met een blusdeken", "Met een poederblusser in het gezicht spuiten"], "B"),
    ]),
    "vca": ("VCA basis kennistoets", "Veilig werken", [
        ("Wat is het doel van een laatste minuut risicoanalyse?", ["Vlak voor de start de risico's op de werkplek beoordelen", "De jaarlijkse risico-inventarisatie vervangen", "Het werk sneller afronden"], "A"),
        ("Welke kleur heeft een gebodsbord?", ["Rood", "Blauw", "Geel"], "B"),
        ("Wat betekent een geel driehoekig bord?", ["Een gebod", "Een waarschuwing voor gevaar", "Een reddingsmiddel"], "B"),
        ("Wie is verantwoordelijk voor het dragen van je beschermingsmiddelen?", ["Alleen de werkgever", "Jij zelf", "De uitvoerder"], "B"),
        ("Vanaf welke hoogte zijn maatregelen tegen valgevaar verplicht?", ["1,5 meter", "2,5 meter", "4 meter"], "B"),
        ("Wat doe je met een beschadigde ladder?", ["Voorzichtig gebruiken", "Markeren en buiten gebruik stellen", "Zelf repareren met tape"], "B"),
        ("Waar staat de afkorting PBM voor?", ["Persoonlijke beschermingsmiddelen", "Preventief beleid medewerkers", "Periodiek bedrijfsmedisch onderzoek"], "A"),
        ("Je ziet een onveilige situatie. Wat doe je?", ["Niets, het is niet jouw taak", "Stoppen, melden en waar het kan veilig maken", "Het later bespreken in het werkoverleg"], "B"),
        ("Vanaf welk dagelijks geluidsniveau is gehoorbescherming verplicht?", ["70 dB(A)", "80 dB(A)", "85 dB(A)"], "C"),
        ("Wat is een werkvergunning?", ["Schriftelijke toestemming voor risicovol werk met afgesproken maatregelen", "Een rijbewijs voor bouwmachines", "Een contract met de opdrachtgever"], "A"),
        ("Welke volgorde van maatregelen is juist?", ["Beschermingsmiddelen, organisatie, bron", "Bron, collectief, individueel, beschermingsmiddelen", "Collectief, beschermingsmiddelen, bron"], "B"),
        ("Hoe til je een zware last?", ["Met gestrekte benen en gebogen rug", "Door de knieën, rug recht, last dicht bij je lichaam", "Snel en met een draai"], "B"),
        ("Wat moet er gebeuren voor je in een besloten ruimte gaat werken?", ["Meten, een werkvergunning en een mangatwacht", "Alleen een zaklamp meenemen", "Even luchten, verder niets"], "A"),
        ("Wat betekent een pictogram met een vlam?", ["Oxiderend", "Ontvlambaar", "Giftig"], "B"),
        ("Waar vind je de gevaren van een stof?", ["In het veiligheidsinformatieblad", "Op de factuur", "In de cao"], "A"),
        ("Er gebeurt een ongeval op de bouwplaats. Wat doe je?", ["Doorwerken en later melden", "Hulp inroepen, de plek veilig maken en melden", "Het slachtoffer naar huis sturen"], "B"),
        ("Wanneer mag je een steiger gebruiken?", ["Als hij is goedgekeurd en er een steigerkaart hangt", "Als hij er stevig uitziet", "Altijd, als je een helm draagt"], "A"),
        ("Mag je onder een hangende last staan?", ["Ja, als je snel bent", "Nee, nooit", "Alleen bij droog weer"], "B"),
        ("Wat doe je met gereedschap met een beschadigde kabel?", ["Afplakken en doorgaan", "Niet gebruiken en melden", "Alleen buiten gebruiken"], "B"),
        ("Wie stelt de risico-inventarisatie en -evaluatie op?", ["De werkgever", "De gemeente", "De vakbond"], "A"),
    ]),
    "heftruck": ("Heftruck kennistoets", "Intern transport", [
        ("Wat controleer je voor je met de heftruck begint?", ["Alleen de brandstof", "Remmen, hydrauliek, banden, verlichting en claxon", "Niets, dat doet de monteur"], "B"),
        ("Hoe rijd je met een last die je zicht belemmert?", ["Achteruit", "Vooruit, iets sneller", "Met de vorken hoog"], "A"),
        ("Op welke hoogte rijd je met de vorken?", ["Zo hoog mogelijk", "Net boven de grond, ongeveer vijftien centimeter", "Op ooghoogte"], "B"),
        ("Mag een collega meerijden op de vorken?", ["Ja, als het kort is", "Nee, nooit", "Alleen met een helm"], "B"),
        ("Wat bepaalt het lastzwaartepunt?", ["Hoeveel je bij een hefhoogte maximaal mag heffen", "De snelheid van de heftruck", "Het onderhoudsschema"], "A"),
        ("Hoe rijd je met een last een helling op?", ["Met de last aan de bovenkant van de helling", "Met de last aan de onderkant van de helling", "Dwars op de helling"], "A"),
        ("De heftruck dreigt te kantelen. Wat doe je?", ["Eruit springen", "Blijven zitten, gordel om, vasthouden en van de kantelrichting af leunen", "Gas geven"], "B"),
        ("Hoe parkeer je de heftruck na gebruik?", ["Voor een nooduitgang", "Op de vaste plek, vorken op de grond, sleutel eruit", "Midden in het gangpad"], "B"),
        ("Wat lees je af op het lastdiagram?", ["Het maximale gewicht bij hefhoogte en lastzwaartepunt", "De brandstofstand", "De rijsnelheid"], "A"),
        ("Wanneer gebruik je de claxon?", ["Bij onoverzichtelijke punten en kruisingen", "Om collega's te groeten", "Nooit binnen"], "A"),
        ("Hoe wissel je de gasfles van een heftruck?", ["Met de motor aan", "Buiten, motor uit, met handschoenen en zonder open vuur", "Binnen naast de acculader"], "B"),
        ("Wat doe je met een beschadigde pallet?", ["Gewoon heffen", "Niet heffen en apart zetten", "Heffen met de vorken extra hoog"], "B"),
    ]),
}
# Exam per course: (item family, how many items, pass mark, minutes).
EXAMS = {"bhv": ("bhv", 12, 8, 30), "bhv-herhaling": ("bhv", 10, 7, 20), "vca": ("vca", 20, 14, 45), "heftruck": ("heftruck", 12, 9, 30)}

EVALUATION_QUESTIONS = [
    ("q1", "De training sloot aan bij mijn werk.", "The training matched my work.", "likert-5"),
    ("q2", "De trainer legde de stof duidelijk uit.", "The trainer explained the material clearly.", "likert-5"),
    ("q3", "Er was genoeg tijd om te oefenen.", "There was enough time to practise.", "likert-5"),
    ("q4", "De organisatie en de locatie waren goed geregeld.", "Organisation and venue were well arranged.", "likert-5"),
    ("q5", "Mijn algemene oordeel over de training.", "My overall rating of the training.", "likert-5"),
    ("q6", "Wat kan er beter?", "What could be better?", "free-text"),
]
# Mean overall score per course; a (course, quarter) pair after an improvement action scores the second value.
QUALITY_BASE = {"SPR": (3.2, 4.2), "HEF": (3.4, 4.2)}
FREE_TEXT = {
    "SPR": ["Het tempo lag voor mij te hoog.", "Meer tijd voor de draaitabellen graag.", "Fijn dat we met eigen bestanden mochten werken."],
    "HEF": ["Te weinig rijtijd, we stonden veel te wachten.", "Goede uitleg van het lastdiagram.", "Meer oefenen op de hellingbaan."],
    "BHV-B": ["De oefenhal was koud in de ochtend.", "Heel praktisch, veel geoefend.", "De reanimatie-oefening was erg leerzaam."],
    "BHV-H": ["Goed om weer te oefenen met de AED.", "Scenario's waren realistisch."],
    "AVG": ["Meer voorbeelden uit de zorg graag.", "Kort en duidelijk.", "De casus over het datalek was nuttig."],
}
IMPROVEMENTS = [
    ("SPR", "Kwartaal 1", "Kwartaal 2", "done",
     "Deelnemers vinden het tempo hoog en het niveauverschil in de groep groot.",
     "Vooraf een korte niveautest, twee niveaugroepen binnen de training en de oefenbestanden een week vooraf beschikbaar."),
    ("HEF", "Kwartaal 1", "Kwartaal 2", "done",
     "Te weinig rijtijd per deelnemer op het parcours; deelnemers staan veel te wachten.",
     "Een tweede heftruck op het parcours en per deelnemer een vast rijschema."),
    ("BHV-B", "Kwartaal 2", "Kwartaal 3", "done",
     "Opmerkingen over de koude oefenhal in de wintermaanden.",
     "De verwarming in de oefenhal laten nakijken en de theorie van de ochtend in Trainingsruimte Noord geven."),
    ("AVG", "Kwartaal 3", "Kwartaal 4", "in-progress",
     "Online deelnemers uit de zorg missen voorbeelden uit hun eigen werk.",
     "Casussen per sector toevoegen, te beginnen met zorg en gemeente."),
]


def stamp(day: dt.date, hour: int, minute: int) -> str:
    """A local Amsterdam timestamp with its offset, e.g. 2025-09-01T09:00:00+02:00."""
    return dt.datetime(day.year, day.month, day.day, hour, minute, tzinfo=AMS).isoformat()


def open_day(day: dt.date) -> bool:
    """A weekday the institute is open, inside the training season."""
    return day.weekday() < 5 and day not in CLOSED_DAYS and FIRST_TRAINING_DAY <= day <= LAST_TRAINING_DAY


def office_day(day: dt.date) -> bool:
    """A weekday the office is open, up to the last day of the year."""
    return day.weekday() < 5 and day not in CLOSED_DAYS and day <= LAST_DAY


def next_office_day(day: dt.date) -> dt.date:
    while not office_day(day):
        day += dt.timedelta(days=1)
    return day


def add_months(day: dt.date, months: int) -> dt.date:
    month = day.month - 1 + months
    year = day.year + month // 12
    month = month % 12 + 1
    return dt.date(year, month, min(day.day, 28))


def slot_times(course: dict, dagdeel: str) -> tuple[tuple[int, int], tuple[int, int]]:
    return (ONLINE_SLOTS if course["room"] == "online" else SLOTS)[dagdeel]


def minutes_of(course: dict, dagdeel: str) -> int:
    (h1, m1), (h2, m2) = slot_times(course, dagdeel)
    return (h2 * 60 + m2) - (h1 * 60 + m1)


def surname(rng: random.Random, used: set[str]) -> str:
    while True:
        name = rng.choice(SURNAME_HEAD) + rng.choice(SURNAME_TAIL)
        if name not in used or len(used) > 200:
            used.add(name)
            return name


def qti(identifier: str, title: str, question: str, options: list[str], correct: str) -> str:
    """A QTI 2.1 choice item, as the app's own item editor writes it (src/views/ItemAuthorView.vue buildQtiBody).

    The take view, the draw resolver and the item analysis read `simpleChoice`
    elements in the imsqti_v2p1 namespace (the dialect learniq labels QTI 2.1
    since learniq #1127). The QTI 3.0 markup this set wrote before rendered
    as placeholder options and never got a distractor analysis.
    """
    def attr(text: str) -> str:
        return escape(text, {'"': "&quot;"})

    choices = "".join(f'<simpleChoice identifier="{"ABC"[i]}">{escape(text)}</simpleChoice>' for i, text in enumerate(options))
    return (
        '<?xml version="1.0" encoding="UTF-8"?><assessmentItem xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1" '
        f'identifier="{attr(identifier)}" title="{attr(title)}" adaptive="false" timeDependent="false">'
        f'<responseDeclaration identifier="RESPONSE" cardinality="single" baseType="identifier"><correctResponse><value>{escape(correct)}</value></correctResponse></responseDeclaration>'
        '<outcomeDeclaration identifier="SCORE" cardinality="single" baseType="float"><defaultValue><value>1</value></defaultValue></outcomeDeclaration>'
        f'<itemBody><p>{escape(question)}</p><choiceInteraction responseIdentifier="RESPONSE" shuffle="false" maxChoices="1">{choices}</choiceInteraction></itemBody></assessmentItem>'
    )


class Scheduler:
    """Places editions on open days without double-booking a trainer or a room."""

    def __init__(self) -> None:
        self.busy: dict[tuple[dt.date, str], set[str]] = {}

    def free(self, slots: list[tuple[dt.date, str]], resources: list[str]) -> bool:
        return all(not (set(resources) & self.busy.get(slot, set())) for slot in slots)

    def book(self, slots: list[tuple[dt.date, str]], resources: list[str]) -> None:
        for slot in slots:
            self.busy.setdefault(slot, set()).update(resources)

    @staticmethod
    def days_from(course: dict, first: dt.date) -> list[dt.date] | None:
        days = [first]
        while len(days) < course["days"]:
            step = {"consecutive": 1, "weekly": 7, "fortnight": 14}[course["spacing"]]
            nxt = days[-1] + dt.timedelta(days=step)
            while not open_day(nxt):
                nxt += dt.timedelta(days=step)
                if nxt > LAST_TRAINING_DAY:
                    return None
            days.append(nxt)
        return days

    @staticmethod
    def slots_of(course: dict, days: list[dt.date]) -> list[tuple[dt.date, str]]:
        if course["half"]:
            return [(d, course["half"]) for d in days]
        return [(d, part) for d in days for part in ("ochtend", "middag")]

    def place(self, course: dict, year: int, month: int, trainer: str) -> list[dt.date]:
        start = dt.date(year, month, 8)
        for preferred in (True, False):
            day = start
            while day <= start + dt.timedelta(days=40):
                if open_day(day) and (not preferred or day.weekday() == course["start"]):
                    days = self.days_from(course, day)
                    if days is not None:
                        slots = self.slots_of(course, days)
                        resources = [trainer, "room:" + course["room"]]
                        if self.free(slots, resources):
                            self.book(slots, resources)
                            return days
                day += dt.timedelta(days=1)
        raise RuntimeError(f"no room for {course['key']} in {year}-{month}")


# --- the story layer: Jansen Installatietechniek in week 41 of 2026 -----------------
# The Warmtepompacademie portal designs tell one story, pinned to Monday 5 October
# 2026 (week 41). It sits on top of the 2025-2026 year: add_story() runs after every
# other object is built and draws no random number, so no existing uuid or value moves.
# Spec: openspec/changes/example-sets-are-the-four-schools/specs/example-sets/spec.md
STORY_TODAY = dt.date(2026, 10, 5)
STORY_YEAR = "2026-2027"
STORY_COMPANY = "Jansen Installatietechniek BV"
# Staff names live in Nextcloud display names, not in the register.
STORY_STAFF = {
    PLANNER: "Sophie van Dam",
    "training-administratie-01": "Rob Maas",
    "training-trainer-10": "Henk Dekker",
    "training-trainer-11": "Fatima Ouali",
}
# The academy's messages to Linda on the Berichten board: enrolment, sender, role, sent at, line, text.
STORY_NOTICES = [
    ("I-2026-0412", "training-administratie-01", "administratie", (dt.date(2026, 10, 5), 8, 12),
     "Nog één gegeven nodig voor het examen van donderdag",
     "Wij missen de geboortedatum van Youssef El Amrani. Vul hem in voor woensdag 7 oktober, 12:00 uur. "
     "Daarna sluit de aanmelding voor het examen."),
    ("I-2026-0431", PLANNER, "planning", (dt.date(2026, 10, 2), 15, 40),
     "Wij hebben uw inschrijving ontvangen",
     "Tom Verbeek en Sanne Kok staan genoteerd voor Lucht-water warmtepomp op 3, 4 en 10 november. "
     "U krijgt uiterlijk dinsdag 6 oktober een bevestiging."),
    ("I-2026-0377", "training-administratie-01", "administratie", (dt.date(2026, 10, 1), 16, 52),
     "Het bewijs van deelname van Sanne Kok staat klaar",
     "Sanne Kok heeft de cursus Waterzijdig inregelen afgerond. U vindt het bewijs van deelname bij de certificaten."),
    ("I-2026-0412", PLANNER, "planning", (dt.date(2026, 9, 16), 10, 5),
     "Uw inschrijving is bevestigd: drie plekken op 8 oktober",
     "Tom Verbeek, Youssef El Amrani en Sanne Kok doen op donderdag 8 oktober de herhaling F-gassen met examen. "
     "Zij hebben zelf de praktische informatie gekregen."),
]
HENK = "training-trainer-10"
FATIMA = "training-trainer-11"
# A day in the praktijkhal: theory in the morning, the hall after lunch.
HALL_SLOTS = {"ochtend": ((8, 30), (12, 0)), "middag": ((12, 45), (16, 30))}
# The external exam institution; the same name and DID as in corporate.py.
EXAM_COOLING = ("Voorbeeld Examencentrum Koudetechniek", "did:web:examencentrum-koudetechniek.example")

# No regulationSlug on the story: corporate.py ships the FGASSEN regulation, and the
# shared-code rule (SharedCodeFilterTest) pins the codes the two sets share to VCA and NIS2.
STORY_COURSES = {
    "FGAS-1": {"name": "F-gassen categorie 1", "regulation": None, "mandatory": True, "tags": ["warmtepompen", "f-gassen", "certificaat"],
               "description": "De opleiding met examen voor wie aan koelcircuits van warmtepompen werkt. Het certificaat verleng je met de herhaling.",
               "lessons": []},
    "BRL6000": {"name": "BRL 6000-21, bovengronds deel", "regulation": None, "mandatory": False, "tags": ["bodemenergie", "certificaat"],
                "description": "Voor monteurs die bodemenergiesystemen aanleggen: het bovengrondse deel van de installatie, met examen.",
                "lessons": []},
    "FGAS-H": {"name": "F-gassen: herhaling en examen", "regulation": None, "mandatory": True, "tags": ["warmtepompen", "f-gassen", "herhaling", "examen"],
               "description": "Een dag om je F-gassencertificaat categorie 1 te verlengen: de regels en de lekcontrole opnieuw, daarna het examen in theorie en praktijk.",
               "lessons": [("Theorie: regels, koudemiddelen en lekcontrole", 1, "ochtend",
                            "Wat de regels vragen, welke koudemiddelen er zijn en hoe je een lekcontrole doet en vastlegt."),
                           ("Examen: theorie en praktijk in de hal", 1, "middag",
                            "Het examen van de exameninstelling: eerst de vragen, daarna de praktijkopdracht aan een opstelling in de hal.")]},
    "WP-B": {"name": "Warmtepompen installeren: basis", "regulation": None, "mandatory": False, "tags": ["warmtepompen", "basis"],
             "description": "Twee dagen voor monteurs die beginnen met warmtepompen: plaatsen, aansluiten en opstarten op echte opstellingen in de praktijkhal.",
             "lessons": [("Dag 1: zo werkt een warmtepomp", 1, None,
                          "De koudekringloop, de soorten warmtepompen en een buitenunit plaatsen in de praktijkhal."),
                         ("Dag 2: aansluiten en opstarten", 2, None,
                          "Een warmtepomp aansluiten op de cv-installatie, vullen, ontluchten en voor het eerst opstarten.")]},
    "WP-LW": {"name": "Lucht-water warmtepomp: ontwerp en inbedrijfstelling", "regulation": None, "mandatory": False,
              "tags": ["warmtepompen", "lucht-water", "gevorderd"],
              "description": "Drie dagen: het juiste vermogen kiezen, de installatie ontwerpen, hem in bedrijf stellen en overdragen aan de bewoner.",
              "lessons": [("Dag 1: warmteverlies en het juiste vermogen", 1, None,
                           "Het warmteverlies van een woning berekenen en een lucht-water warmtepomp kiezen die past."),
                          ("Dag 2: het ontwerp van de installatie", 2, None,
                           "Afgifte, buffervat en warm tapwater: een ontwerp maken voor een echte woning."),
                          ("Dag 3: inbedrijfstelling en overdracht", 3, None,
                           "De installatie in bedrijf stellen, de instellingen vastleggen en de bewoner uitleggen hoe hij werkt.")]},
    "WZI": {"name": "Waterzijdig inregelen", "regulation": None, "mandatory": False, "tags": ["warmtepompen", "inregelen", "basis"],
            "description": "Een dag inregelen: het debiet per radiator of groep berekenen, instellen en meten, zodat het hele huis warm wordt.",
            "lessons": [("Waterzijdig inregelen in de praktijk", 1, None,
                         "Het debiet per radiator of groep berekenen, de installatie inregelen en het resultaat meten.")]},
    "WP-HY": {"name": "Hybride warmtepomp", "regulation": None, "mandatory": False, "tags": ["warmtepompen", "hybride"],
              "description": "Een dag over de hybride warmtepomp naast de cv-ketel: plaatsen, aansluiten en de regeling instellen.",
              "lessons": [("Hybride warmtepomp plaatsen en instellen", 1, None,
                           "De hybride warmtepomp naast de cv-ketel plaatsen, aansluiten en de regeling zo instellen dat hij de ketel aanvult.")]},
    "WP-S": {"name": "Storingen zoeken aan warmtepompen", "regulation": None, "mandatory": False, "tags": ["warmtepompen", "storingen", "praktijk"],
             "description": "Een praktijkdag: storingen herkennen, meten en verhelpen aan echte opstellingen in de praktijkhal.",
             "lessons": [("Storingen zoeken in de praktijk", 1, None,
                          "Storingscodes lezen, meten aan de koudekringloop en de storing verhelpen aan een opstelling in de hal.")]},
}

# academy-invoices-on-the-portal T4. The two invoiced courses of the boards, priced excluding VAT
# (board Artikel: "Prijs zonder btw, met examen en lunch"): (amount, VAT rate, price note).
STORY_PRICES = {
    "FGAS-H": (450.0, 21, "Met examen en lunch."),
    "WZI": (295.5, 21, "Met lunch."),
}
# The board's two invoices (warmtepompacademie/Documenten): booking number -> (shillinq invoice id, status).
# Shillinq owns the invoice; learniq keeps only its id and status on the booking. F-2026-1184 is the
# F-gassen booking of 3 places, open until 22 October; F-2026-1122 is Waterzijdig inregelen, paid on
# 24 September. The ids name shillinq objects, so they are outside this set's ee06 namespace (which
# the descriptor contract resolves inside the set); a shillinq academy example set carries them.
STORY_INVOICES = {
    412: ("a0c40000-0000-4000-8000-000000001184", "open"),
    377: ("a0c40000-0000-4000-8000-000000001122", "paid"),
}

# The company's register entries (invented: a KvK number starting with 0 is never issued).
STORY_KVK = "09412000"
# The identity reference the eHerkenning stub returns for Linda; the employer account is invited with it.
STORY_EHERKENNING = "eherkenning-jansen-installatietechniek"
# When the planner confirmed the places: (day, hour, minute) per booking number.
STORY_CONFIRMED = {377: (dt.date(2026, 9, 9), 11, 0), 412: (dt.date(2026, 9, 16), 10, 15), 425: (dt.date(2026, 9, 23), 9, 30)}

# The four employees of Jansen Installatietechniek. Youssef's birth date is missing on
# purpose: the portal asks Linda for it before the F-gassen exam (birthDate absent).
STORY_PEOPLE = [
    ("tom", "Tom", "Verbeek", "1988-06-12"),
    ("youssef", "Youssef", "El Amrani", None),
    ("sanne", "Sanne", "Kok", "1993-02-27"),
    ("daan", "Daan", "Visser", "2001-09-04"),
]

# exam-registration-and-certificate-issue. Where the employees were born: the examining body asks for it
# besides the name and the birth date. Only the export of the registration list carries it.
STORY_BIRTHPLACE = {"tom": "Utrecht", "youssef": "Amersfoort", "sanne": "Zeist", "daan": "Houten"}
# The registration of the 8 October F-gassen exam: closes on Wednesday 7 October at 12.00 (board LqRoleC);
# Linda's task for Youssef's birth date was seen on the morning of today.
STORY_EXAM_CLOSES = (dt.date(2026, 10, 7), 12, 0)
STORY_EMPLOYER_TOLD = (STORY_TODAY, 7, 45)

# The editions: (course, inschrijving number, trainer, days, people, enrolment lifecycle, enrolled at).
# The inschrijving number I-2026-NNNN has no field of its own; Enrolment.volgnummer carries NNNN.
STORY_EDITIONS = [
    ("WZI", 377, FATIMA, [dt.date(2026, 10, 1)], ["sanne"], "completed", (dt.date(2026, 9, 8), 10, 20)),
    ("FGAS-H", 412, HENK, [dt.date(2026, 10, 8)], ["tom", "youssef", "sanne"], "active", (dt.date(2026, 9, 14), 9, 40)),
    ("WZI", None, FATIMA, [dt.date(2026, 10, 15)], [], None, None),
    ("WP-B", 425, FATIMA, [dt.date(2026, 10, 20), dt.date(2026, 10, 21)], ["daan"], "active", (dt.date(2026, 9, 21), 14, 5)),
    ("WP-LW", 431, HENK, [dt.date(2026, 11, 3), dt.date(2026, 11, 4), dt.date(2026, 11, 10)], ["tom", "sanne"], "pending",
     (dt.date(2026, 10, 2), 15, 20)),
]


# Places per course date (board Home, "Eerstvolgende cursusdagen"): capacity
# minus the places taken gives "Nog 1 plek", "6 plekken vrij", "Nog 3 plekken".
STORY_CAPACITY = {
    ("FGAS-H", dt.date(2026, 10, 8)): 4,
    ("WZI", dt.date(2026, 10, 15)): 6,
    ("WP-B", dt.date(2026, 10, 20)): 4,
    ("WP-LW", dt.date(2026, 11, 3)): 12,
}


# training-provider-course-days. What a participant brings to an F-gassen day (board MobileDetail, "Meenemen").
STORY_BRING_LIST = {
    "FGAS-H": ["Een geldig legitimatiebewijs", "Uw huidige F-gassencertificaat", "Werkschoenen en werkkleding"],
}
# A second client company whose bookings fill the course days of the planner's Today (invented KvK number).
STORY_OTHER_COMPANY = ("Klimaattechniek De Boer", "09413000")
# Course days with a minimum and a decision date: (course, day, trainer, capacity, minimum, decide by, places booked, booking state).
# Hybride warmtepomp on 22 October has 4 of minimum 6 and is decided by Thursday 8 October (board LqToday);
# 26 November has 9 places free. The 5 October practical day is split into a morning and an afternoon (board LqRoleB).
STORY_COURSE_DAYS = [
    ("WP-HY", dt.date(2026, 10, 22), FATIMA, 12, 6, dt.date(2026, 10, 8), 4, "confirmed"),
    ("WP-HY", dt.date(2026, 11, 26), FATIMA, 12, 6, dt.date(2026, 11, 12), 3, "received"),
    ("WP-S", dt.date(2026, 10, 5), HENK, 9, 6, dt.date(2026, 9, 24), 9, "confirmed"),
]
# The parts of the 5 October practical day.
STORY_PARTS = {"morning": "ochtend", "afternoon": "middag"}


@dataclass(frozen=True)
class AwardTerms:
    """What a story credential is (badge or certificate), when it was issued and by whom (name, did)."""

    kind: str
    issued: str
    issuer: tuple[str, str]


@dataclass(frozen=True)
class StoryAward:
    """A story credential: its holder's profile, its course, its terms and the extra fields it carries."""

    profile: dict
    course: dict
    terms: AwardTerms
    fields: dict


def story_credential(b: Builder, award: StoryAward) -> dict:
    """A credential in the shape the set's own credential() writes, for a story course and any issuer."""
    profile, course, fields = award.profile, award.course, award.fields
    kind, issued, (name, did) = award.terms.kind, award.terms.issued, award.terms.issuer
    domain = did.removeprefix("did:web:")
    obj = b.add("credential", {
        "learnerId": profile["uuid"], "learnerUserId": profile["ncUserId"], "courseId": course["uuid"], "kind": kind,
        "issuedAt": issued, "issuerDid": did, "signature": "", "openbadges3Payload": {}, "issuedBy": name, **fields,
    })
    obj["signature"] = f"voorbeeld.{obj['slug']}.niet-geldig"
    obj["verificationUrl"] = f"https://{domain}/verify/{obj['uuid']}"
    obj["openbadges3Payload"] = {
        "@context": ["https://www.w3.org/ns/credentials/v2", "https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json"],
        "id": f"urn:uuid:{obj['uuid']}", "type": ["VerifiableCredential", "OpenBadgeCredential"],
        "issuer": {"id": did, "type": ["Profile"], "name": name}, "validFrom": issued,
        "credentialSubject": {"type": ["AchievementSubject"], "achievement": {
            "id": f"https://{domain}/achievements/{course['code'].lower()}", "type": ["Achievement"], "name": course["name"],
            "description": course["description"]}},
    }
    if obj.get("expiresAt"):
        obj["openbadges3Payload"]["validUntil"] = obj["expiresAt"]
    return obj


@dataclass(frozen=True)
class Applicant:
    """The person in an admission: given name, family name and birth date."""

    given: str
    family: str
    birth: dt.date


@dataclass(frozen=True)
class Application:
    """An admission to write: its round, its applicant, the day it came in and its lifecycle."""

    round: dict
    person: Applicant
    submitted: dt.date
    lifecycle: str


NL_WEEKDAYS = ["maandag", "dinsdag", "woensdag", "donderdag", "vrijdag", "zaterdag", "zondag"]
EXAM_TAGS = {"examen", "certificaat"}


@dataclass(frozen=True)
class Booking:
    """An employer's booking with its course, its sessions and its (enrolment, profile) participants."""

    record: dict
    course: dict
    sessions: list[dict]
    participants: list[tuple[dict, dict]]


@dataclass(frozen=True)
class BookingContext:
    """What a booking's facts read besides the booking: credentials by renewal enrolment, trainer name and place."""

    renewed: dict
    trainer: str | None
    place: str | None


def employer_booking_facts(order: Booking, context: BookingContext) -> dict:
    """A port of lib/Service/Portal/EmployerBookingFacts.php::derive(); EmployerBookingFactsTest checks the two agree
    on the seeded bookings (employer-portal-audience)."""
    booking, course, sessions = order.record, order.course, order.sessions
    days = sorted({parse_moment(x["startsAt"]).date() for x in sessions})
    first = days[0] if days else None
    participants = sorted([p for p in order.participants if p[0].get("lifecycle") != "withdrawn"], key=lambda p: p[0]["uuid"])
    lifecycle = booking_lifecycle(booking, [e.get("lifecycle", "pending") for e, _p in participants])
    needs = bool(EXAM_TAGS & {t.lower() for t in course.get("tags", [])}) and lifecycle in ("received", "confirmed")
    enrolments, names, refs, missing = {}, [], [], 0
    for e, p in participants:
        name = f"{p.get('givenName', '')} {p.get('familyName', '')}".strip()
        fields = participant_facts(p, name, context.renewed.get(e["uuid"]), needs, first)
        fields["step"] = participant_step(lifecycle, fields["detailsStatus"])
        missing += fields["detailsStatus"] == "birth-date-missing"
        enrolments[e["uuid"]] = fields
        names.append(name)
        refs.append(p["uuid"])
    places = max(1, int(booking.get("participantCount") or len(participants)))
    open_places = max(0, places - len(participants))
    if lifecycle in ("completed", "cancelled"):
        status = lifecycle
    else:
        status = "waiting-for-you" if open_places or missing else lifecycle
    note = status_note(booking, lifecycle, status, (places, open_places, missing))
    label = day_label(days)
    time_label = first_day_times(sessions, first)
    course_name = (course.get("name") or "").strip() or None
    day = {"firstDay": first.isoformat() if first else None, "dayLabel": label, "timeLabel": time_label, "placeLabel": context.place,
           "trainerName": context.trainer, "upcoming": lifecycle in ("received", "confirmed"),
           "bringList": [x.strip() for x in course.get("bringList") or [] if isinstance(x, str) and x.strip()]}
    for key in enrolments:
        enrolments[key].update(day)
    return {
        "booking": {
            "courseName": course_name,
            "bookingLabel": ", ".join(x for x in [course.get("name", "").strip(), label or ""] if x) or None,
            "upcoming": lifecycle in ("received", "confirmed"),
            "firstDay": first.isoformat() if first else None, "dayLabel": label, "timeLabel": time_label,
            "placeLabel": context.place, "trainerName": context.trainer, "participantRefs": refs, "participantNames": ", ".join(names) or None,
            "missingDetailsCount": missing, "lifecycle": lifecycle, "employerStatus": status, "statusNote": note,
            "detailsDueAt": booking_due(first),
        },
        "enrolments": enrolments,
    }


def parse_moment(value: str | None) -> dt.datetime | None:
    return dt.datetime.fromisoformat(value).astimezone(AMS) if value else None


def day_and_date(d: dt.date) -> str:
    return f"{NL_WEEKDAYS[d.weekday()]} {d.day} {MAAND[d.month - 1]}"


def list_of(items: list[str]) -> str:
    return items[0] if len(items) == 1 else ", ".join(items[:-1]) + " en " + items[-1]


def booking_due(first: dt.date | None) -> str | None:
    """Noon on the last weekday before the first training day."""
    if first is None:
        return None
    d = first - dt.timedelta(days=1)
    while d.weekday() > 4:
        d -= dt.timedelta(days=1)
    return stamp(d, 12, 0)


def invoice_attention(booking: dict) -> bool:
    """CourseBooking.invoiceAttention, the calculation the register declares: confirmed or completed, and no
    invoice yet or an overdue one (academy-invoices-on-the-portal T3)."""
    past_confirmation = booking.get("lifecycle") in ("confirmed", "completed")
    return past_confirmation and (not booking.get("invoiceRef") or booking.get("invoiceStatus") == "overdue")


def booking_lifecycle(booking: dict, states: list[str]) -> str:
    """The booking's lifecycle, read from its participants' enrolments."""
    if not states:
        return booking.get("lifecycle") if booking.get("lifecycle") in ("cancelled", "confirmed") else "received"
    if all(x in ("completed", "failed") for x in states):
        return "completed"
    return "confirmed" if "active" in states else "received"


def participant_step(lifecycle: str, details_status: str) -> str | None:
    """A port of EmployerBookingFacts::participantStep(): the participant's current step of his booking."""
    if lifecycle == "completed":
        return "result"
    if lifecycle == "confirmed":
        return "details" if details_status != "complete" else "course-day"
    return "confirmed" if lifecycle == "received" else None


def participant_facts(p: dict, name: str, credential: dict | None, needs: bool, first: dt.date | None) -> dict:
    """One participant's facts: the certificate line, and the open task when an exam needs a missing birth date."""
    line, valid_until = None, None
    if credential and credential.get("expiresAt"):
        x = parse_moment(credential["expiresAt"])
        line = f"Certificaat geldig tot {x.day} {MAAND[x.month - 1]} {x.year}"
        valid_until = x.date().isoformat()
    fields = {"detailsStatus": "complete", "openTask": None, "openTaskNote": None, "openTaskDueAt": None, "certificateLine": line,
              "certificateValidUntil": valid_until}
    if needs and not p.get("birthDate"):
        given = p.get("givenName", "").strip()
        weekday = f" {NL_WEEKDAYS[first.weekday()]}" if first else ""
        fields.update({"detailsStatus": "birth-date-missing", "openTask": f"Vul de geboortedatum van {name} in",
                       "openTaskNote": f"{given} doet{weekday} examen. Zonder geboortedatum kunnen wij {given} niet aanmelden.",
                       "openTaskDueAt": booking_due(first)})
    return fields


def status_note(booking: dict, lifecycle: str, status: str, counts: tuple[int, int, int]) -> str | None:
    """The line under the employer status; counts are (places, open places, participants missing a birth date)."""
    places, open_places, missing = counts
    if status == "waiting-for-you" and open_places:
        return "Vul de naam van 1 deelnemer in" if open_places == 1 else f"Vul de namen van {open_places} deelnemers in"
    if status == "waiting-for-you":
        return f"Geboortedatum van {missing} {'deelnemer' if missing == 1 else 'deelnemers'} ontbreekt"
    if lifecycle == "confirmed":
        return "De plek staat vast" if places == 1 else "De plekken staan vast"
    if lifecycle == "received" and booking.get("requestedAt"):
        d, count = parse_moment(booking["requestedAt"]).date(), 2
        while count:
            d += dt.timedelta(days=1)
            if d.weekday() < 5:
                count -= 1
        return "Bevestiging uiterlijk " + day_and_date(d)
    return "Afgerond" if lifecycle == "completed" else None


def day_label(days: list[dt.date]) -> str | None:
    """The training days as one phrase: each day for one or two, the day numbers per month for more."""
    if not days:
        return None
    if len(days) <= 2:
        parts = []
        for i, d in enumerate(days):
            same = i + 1 < len(days) and days[i + 1].strftime("%Y-%m") == d.strftime("%Y-%m")
            parts.append(f"{NL_WEEKDAYS[d.weekday()]} {d.day}" if same else day_and_date(d))
        return " en ".join(parts)
    months: dict[str, list[str]] = {}
    for d in days:
        months.setdefault(MAAND[d.month - 1], []).append(str(d.day))
    return list_of([f"{list_of(v)} {k}" for k, v in months.items()])


def first_day_times(sessions: list[dict], first: dt.date | None) -> str | None:
    """From the first session's start to the last session's end on the first day, e.g. "08.30 tot 16.30 uur"."""
    first_sessions = [x for x in sessions if first and parse_moment(x["startsAt"]).date() == first]
    if not first_sessions:
        return None
    return (min(parse_moment(x["startsAt"]).strftime("%H.%M") for x in first_sessions) + " tot "
            + max(parse_moment(x["endsAt"]).strftime("%H.%M") for x in first_sessions) + " uur")


def stamp_employer_copies(b: Builder) -> None:
    """The readable copies ReadableCopies writes on a live save (employer-portal-audience): every profile's
    fullName, and every enrolment's learnerName, courseName and organisationRef. Runs last; no random number."""
    profiles = {p["uuid"]: p for p in b.buckets["learner-profile"]}
    courses = {c["uuid"]: c for c in b.buckets["course"]}
    for p in profiles.values():
        p["fullName"] = f"{p.get('givenName', '')} {p.get('familyName', '')}".strip() or None
    for e in b.buckets["enrolment"]:
        p = profiles.get(e.get("learnerRef") or "")
        e["learnerName"] = p["fullName"] if p else None
        e["courseName"] = (courses.get(e.get("courseId") or "", {}).get("name") or "").strip() or None
        e["organisationRef"] = p.get("organisationRef") if p else None


def stamp_certificate_copies(b: Builder) -> None:
    """The readable copies CertificateCopies writes on a live save (portal-certificates): holder, course,
    employer, "Geldig tot ..." and the booked renewal. Runs last; no random number."""
    profiles = {p["uuid"]: p for p in b.buckets["learner-profile"]}
    courses = {c["uuid"]: c for c in b.buckets["course"]}
    enrolments = {e["uuid"]: e for e in b.buckets["enrolment"]}
    first_day: dict[str, dt.date] = {}
    for x in b.buckets["session"]:
        d = dt.datetime.fromisoformat(x["startsAt"]).astimezone(AMS).date()
        if x["cohortId"] not in first_day or d < first_day[x["cohortId"]]:
            first_day[x["cohortId"]] = d
    for c in b.buckets["credential"]:
        p = profiles.get(c.get("learnerId") or "")
        name = f"{p.get('givenName', '')} {p.get('familyName', '')}".strip() if p else ""
        c["learnerName"] = name or None
        c["courseName"] = (courses.get(c.get("courseId") or "", {}).get("name") or "").strip() or None
        c["organisationRef"] = p.get("organisationRef") if p else None
        valid = None
        if c.get("expiresAt"):
            x = dt.datetime.fromisoformat(c["expiresAt"]).astimezone(AMS)
            valid = f"Geldig tot {x.day} {MAAND[x.month - 1]} {x.year}"
        c["validUntilLabel"] = valid
        renewal = None
        e = enrolments.get(c.get("renewalEnrolmentId") or "")
        if e and e.get("lifecycle") in ("pending", "active") and e.get("cohortId") in first_day:
            d = first_day[e["cohortId"]]
            renewal = f"Herhaling op {d.day} {MAAND[d.month - 1]}"
        c["renewalLine"] = renewal


def certificate_files(b: Builder) -> list[dict]:
    """The PDF of every issued certificate of the story company (school-documents-on-the-portal T6), so Linda's
    "Alle geldige certificaten downloaden" bundles them. The file is named as the ZIP names it (holder - course),
    and its id is written onto the certificate's pdfDocumentRef once the load keeps it; the certificate reads
    rendered from the start. Runs after stamp_certificate_copies; draws no random number."""
    company = next(o["uuid"] for o in b.buckets["client-organisation"] if o["name"] == STORY_COMPANY)
    files = []
    for c in b.buckets["credential"]:
        if c.get("organisationRef") != company or c.get("kind") != "certificate" or c.get("lifecycle") != "issued":
            continue
        c["pdfRenderStatus"] = "rendered"
        issued = dt.datetime.fromisoformat(c["issuedAt"]).astimezone(AMS)
        entry = file_of(c, f"{c['learnerName']} - {c['courseName']}.pdf", f"{c['courseName']}: {c['learnerName']}", [
            f"Uitgegeven door {c['issuedBy']} op {issued.day} {MAAND[issued.month - 1]} {issued.year}",
            c.get("validUntilLabel") or "Zonder einddatum", "", f"Controleer dit certificaat op {c['verificationUrl']}",
        ])
        entry["fileIdField"] = "pdfDocumentRef"
        files.append(entry)
    return files


def add_story(b: Builder, school: dict, location: dict) -> None:
    """Jansen Installatietechniek BV and its four installers at the Warmtepompacademie, week 41 of 2026.

    Linda Jansen is the employer and training contact. The set models a client
    company as a contact person (a learner profile with the manager role and the
    company as department) whose ncUserId is the managerId of its employees, so
    Linda is that, and the four installers are participants. Every date is
    absolute and comes from the portal designs.
    """
    JansenStory(b, school, location).add()


class JansenStory:
    """The objects of Jansen Installatietechniek's week 41 of 2026, added in a fixed order."""

    def __init__(self, b: Builder, school: dict, location: dict) -> None:
        self.b = b
        self.school = school
        self.location = location

    def add(self) -> None:
        self.add_rooms()
        self.add_courses()
        self.add_people()
        self.add_trainers()
        self.add_editions()
        self.add_credentials()
        self.add_course_days()
        self.add_booking_facts()
        self.add_invoices()
        self.add_exam_registration()
        self.add_notices()

    def add_rooms(self) -> None:
        """Rooms in the praktijkhal."""
        lokaal = self.b.add("room", {"name": "Lokaal 2", "code": "WPA-L2", "capacity": 12, "kind": "classroom",
                                     "facilities": ["beamer", "whiteboard"], "buildingCode": "00X600", "floor": "0"})
        hal = self.b.add("room", {"name": "Praktijkhal", "code": "WPA-HAL", "capacity": 12, "kind": "other",
                                  "facilities": ["werkende lucht-water warmtepompen", "hybride opstellingen", "bodemwarmtepomp", "meetapparatuur"],
                                  "buildingCode": "00X600", "floor": "0"})
        self.room_of = {"ochtend": lokaal, "middag": hal}

    def add_courses(self) -> None:
        """The catalogue courses of the story, with their lessons."""
        self.courses: dict[str, dict] = {}
        self.lessons: dict[str, list[tuple[dict, int, str | None]]] = {}
        for key, spec in STORY_COURSES.items():
            fields = {
                "code": f"{key}-2627", "name": spec["name"], "name_nl": spec["name"], "description": spec["description"], "level": "corporate",
                "language": "nl", "tags": list(spec["tags"]), "mandatoryTraining": spec["mandatory"], "lifecycle": "published",
            }
            if spec["regulation"]:
                fields["regulationSlug"] = spec["regulation"]
            if key in STORY_PRICES:
                amount, vat, note = STORY_PRICES[key]
                fields.update({"price": {"amount": amount, "currency": "EUR"}, "vatRate": vat, "priceNote": note})
            self.courses[key] = self.b.add("course", fields)
            self.lessons[key] = []
            for order, (title, day, part, text) in enumerate(spec["lessons"], start=1):
                if part is None:
                    minutes = sum((h2 * 60 + m2) - (h1 * 60 + m1) for (h1, m1), (h2, m2) in HALL_SLOTS.values())
                else:
                    (h1, m1), (h2, m2) = HALL_SLOTS[part]
                    minutes = (h2 * 60 + m2) - (h1 * 60 + m1)
                row = self.b.add("lesson", {
                    "courseId": self.courses[key]["uuid"], "name": title, "order": order, "contentType": "text",
                    "blocks": [{"blockId": "b1", "type": "richText", "order": 1, "text": text}],
                    "durationMinutes": minutes, "learningObjectives": [text], "mandatoryTraining": spec["mandatory"], "lifecycle": "published",
                })
                if spec["regulation"]:
                    row["regulationSlug"] = spec["regulation"]
                self.lessons[key].append((row, day, part))
        self.courses["FGAS-1"]["renewalCourseSlug"] = self.courses["FGAS-H"]["slug"]

    def add_people(self) -> None:
        """Linda Jansen and her four installers."""
        contacts = [p for p in self.b.buckets["learner-profile"] if p["ncUserId"].startswith("training-contactpersoon-")]
        participants = [p for p in self.b.buckets["learner-profile"] if p["ncUserId"].startswith("training-deelnemer-")]
        self.linda = self.b.add("learner-profile", {
            "ncUserId": f"training-contactpersoon-{len(contacts) + 1:03d}", "givenName": "Linda", "familyName": "Jansen",
            "roles": ["manager"], "eduPersonAffiliation": ["affiliate"], "department": STORY_COMPANY,
            "parentIds": [], "guardianRefs": [], "lifecycle": "active",
        })
        self.company = self.b.add("client-organisation", {
            "name": STORY_COMPANY, "kvkNumber": STORY_KVK, "eherkenningRef": STORY_EHERKENNING, "contactName": "Linda Jansen",
            "contactEmail": "linda.jansen@jansen-installatietechniek.example", "locationId": self.location["uuid"], "lifecycle": "active",
        })
        self.people: dict[str, dict] = {}
        for n, (key, given, family, birth) in enumerate(STORY_PEOPLE, start=len(participants) + 1):
            fields = {"ncUserId": f"training-deelnemer-{n:03d}", "givenName": given, "familyName": family}
            if birth is not None:
                fields["birthDate"] = birth
            fields["placeOfBirth"] = STORY_BIRTHPLACE[key]
            fields.update({
                "schoolId": self.school["uuid"], "roles": ["learner"], "eduPersonAffiliation": ["affiliate"], "managerId": self.linda["ncUserId"],
                "department": f"{STORY_COMPANY}/Montage", "parentIds": [], "guardianRefs": [], "lifecycle": "active",
                "organisationRef": self.company["uuid"],
            })
            self.people[key] = self.b.add("learner-profile", fields)

    def add_trainers(self) -> None:
        """Staff: the planner and the administration exist; the two trainers are new."""
        working: dict[str, set[int]] = {}
        for _key, _number, trainer, days, _who, _state, _at in STORY_EDITIONS:
            working.setdefault(trainer, set()).update(d.weekday() for d in days)
        for trainer, quals in ((HENK, ["trainer F-gassen en koudetechniek", "trainer warmtepompen"]),
                               (FATIMA, ["trainer warmtepompen", "trainer inregelen en hydrauliek"])):
            self.b.add("staff", {"ncUserId": trainer, "roles": ["teacher"], "qualifications": quals,
                                 "workingDays": [WEEKDAYS[i] for i in sorted(working[trainer])]})

    def add_editions(self) -> None:
        """Editions: a cohort, who teaches it, a morning and an afternoon session per day, the enrolments."""
        self.enrolments: dict[tuple[int, str], dict] = {}
        self.bookings: list[tuple[dict, dict, list[dict], list[dict]]] = []
        for key, number, trainer, days, who, state, enrolled in STORY_EDITIONS:
            course = self.courses[key]
            done = days[-1] < STORY_TODAY
            first = days[0]
            cohort = self.b.add("cohort", {
                "name": f"{course['name']}, {first.day} {MAAND[first.month - 1]} {first.year}",
                "period": f"{MAAND[first.month - 1].capitalize()} {first.year}", "academicYear": STORY_YEAR,
                "teacherIds": [trainer], "learnerIds": [self.people[p]["ncUserId"] for p in who],
                "lifecycle": "completed" if done else "planned", "locationId": self.location["uuid"],
                "notes": "In de praktijkhal: theorie in Lokaal 2, na de lunch in de hal.", "kind": "teaching", "courseId": course["uuid"],
                **({"capacity": STORY_CAPACITY[(key, first)]} if (key, first) in STORY_CAPACITY else {}),
            })
            self.b.add("subjectteacherassignment", {"cohortId": cohort["uuid"], "courseId": course["uuid"], "teacherId": trainer})
            sessions = []
            for day_number, d in enumerate(days, start=1):
                for part in ("ochtend", "middag"):
                    (h1, m1), (h2, m2) = HALL_SLOTS[part]
                    lesson = next((row for row, day, p in self.lessons[key] if day == day_number and p in (None, part)), None)
                    when = f"{d.day} {MAAND[d.month - 1]} {d.year}"
                    title = f"{course['name']}, {part} ({when})" if len(days) == 1 else f"{course['name']}, dag {day_number} {part} ({when})"
                    sessions.append((self.b.add("session", {
                        "cohortId": cohort["uuid"], "courseId": course["uuid"], "lessonId": lesson["uuid"] if lesson else None, "title": title,
                        "startsAt": stamp(d, h1, m1), "endsAt": stamp(d, h2, m2), "location": f"{self.room_of[part]['name']}, {self.location['name']}",
                        "roomId": self.room_of[part]["uuid"], "lifecycle": "completed" if done else "scheduled",
                    }), d, part))
            booking = None
            if number is not None:
                confirmed = STORY_CONFIRMED.get(number)
                booking = self.b.add("course-booking", {
                    "organisationRef": self.company["uuid"], "bookingNumber": f"I-2026-{number:04d}", "cohortId": cohort["uuid"],
                    "courseId": course["uuid"], "participantCount": len(who), "requestedAt": stamp(*enrolled),
                    "requestedByName": "Linda Jansen", "confirmedAt": stamp(*confirmed) if confirmed else None, "lifecycle": "received",
                })
                self.bookings.append((booking, course, [s for s, _d, _p in sessions], []))
            for p in who:
                profile = self.people[p]
                fields = {
                    "learnerId": profile["ncUserId"], "learnerRef": profile["uuid"], "courseId": course["uuid"], "source": "hr",
                    "mandatory": bool(STORY_COURSES[key]["mandatory"]), "managerId": self.linda["ncUserId"], "cohortId": cohort["uuid"],
                    "lifecycle": state, "locationId": self.location["uuid"], "volgnummer": number,
                    "requestedAt": stamp(*enrolled),
                }
                if STORY_COURSES[key]["regulation"]:
                    fields["regulationSlug"] = STORY_COURSES[key]["regulation"]
                if booking is not None:
                    fields["bookingRef"] = booking["uuid"]
                    fields["organisationRef"] = self.company["uuid"]
                self.enrolments[(number, p)] = self.b.add("enrolment", fields)
                if booking is not None:
                    self.bookings[-1][3].append(self.enrolments[(number, p)])
                if not done:
                    continue
                for session, d, part in sessions:
                    (h1, m1), (h2, m2) = HALL_SLOTS[part]
                    self.b.add("attendance-record", {
                        "sessionId": session["uuid"], "learnerId": profile["ncUserId"], "learnerRef": profile["uuid"], "cohortId": cohort["uuid"],
                        "status": "present", "minutesAttended": (h2 * 60 + m2) - (h1 * 60 + m1), "markedBy": trainer,
                        "markedAt": stamp(d, h1, m1 + 10), "reason": None, "excuseRequestId": None,
                    })

    def add_course_days(self) -> None:
        """training-provider-course-days: what to bring to the F-gassen day, and course days with a minimum and a
        decision date, booked by a second company. A day held in parts has one session with a morning and an afternoon."""
        for key, lines in STORY_BRING_LIST.items():
            self.courses[key]["bringList"] = list(lines)
        name, kvk = STORY_OTHER_COMPANY
        company = self.b.add("client-organisation", {
            "name": name, "kvkNumber": kvk, "contactName": "Erik de Boer", "contactEmail": "planning@klimaattechniek-deboer.example",
            "locationId": self.location["uuid"], "lifecycle": "active",
        })
        for number, (key, day, trainer, capacity, minimum, decide_by, places, state) in enumerate(STORY_COURSE_DAYS, start=501):
            course = self.courses[key]
            done = day < STORY_TODAY
            cohort = self.b.add("cohort", {
                "name": f"{course['name']}, {day.day} {MAAND[day.month - 1]} {day.year}",
                "period": f"{MAAND[day.month - 1].capitalize()} {day.year}", "academicYear": STORY_YEAR,
                "teacherIds": [trainer], "learnerIds": [], "lifecycle": "completed" if done else "planned",
                "locationId": self.location["uuid"], "kind": "teaching", "courseId": course["uuid"],
                "capacity": capacity, "minParticipants": minimum, "goDecisionBy": decide_by.isoformat(),
            })
            self.b.add("subjectteacherassignment", {"cohortId": cohort["uuid"], "courseId": course["uuid"], "teacherId": trainer})
            lesson = self.lessons[key][0][0] if self.lessons[key] else None
            when = f"{day.day} {MAAND[day.month - 1]} {day.year}"
            sessions = []
            if key == "WP-S":
                (h1, m1), _ = HALL_SLOTS["ochtend"]
                _, (h2, m2) = HALL_SLOTS["middag"]
                sessions.append(self.b.add("session", {
                    "cohortId": cohort["uuid"], "courseId": course["uuid"], "lessonId": lesson["uuid"] if lesson else None,
                    "title": f"{course['name']} ({when})", "startsAt": stamp(day, h1, m1), "endsAt": stamp(day, h2, m2),
                    "location": f"{self.room_of['middag']['name']}, {self.location['name']}", "roomId": self.room_of["middag"]["uuid"],
                    "lifecycle": "scheduled",
                    "parts": [{"key": part, "startsAt": stamp(day, *HALL_SLOTS[slot][0]), "endsAt": stamp(day, *HALL_SLOTS[slot][1])}
                              for part, slot in STORY_PARTS.items()],
                }))
            else:
                for part in ("ochtend", "middag"):
                    (h1, m1), (h2, m2) = HALL_SLOTS[part]
                    sessions.append(self.b.add("session", {
                        "cohortId": cohort["uuid"], "courseId": course["uuid"], "lessonId": lesson["uuid"] if lesson else None,
                        "title": f"{course['name']}, {part} ({when})", "startsAt": stamp(day, h1, m1), "endsAt": stamp(day, h2, m2),
                        "location": f"{self.room_of[part]['name']}, {self.location['name']}", "roomId": self.room_of[part]["uuid"],
                        "lifecycle": "scheduled",
                    }))
            booking = self.b.add("course-booking", {
                "organisationRef": company["uuid"], "bookingNumber": f"I-2026-{number:04d}", "cohortId": cohort["uuid"],
                "courseId": course["uuid"], "participantCount": places, "requestedAt": stamp(day - dt.timedelta(days=40), 10, 0),
                "requestedByName": "Erik de Boer", "lifecycle": state,
            })
            # No participants are named yet; add_booking_facts still writes what the server derives for the booking.
            self.bookings.append((booking, course, sessions, []))

    def add_credentials(self) -> None:
        """Sanne's proof of participation for Waterzijdig inregelen, ready on Thursday 1 October at 16.52,
        and the certificates the company holds."""
        story_credential(self.b, StoryAward(self.people["sanne"], self.courses["WZI"], AwardTerms("badge", stamp(dt.date(2026, 10, 1), 16, 52), (INSTITUTE, ISSUER_DID)),
                                            {"source": "auto", "enrolmentId": self.enrolments[(377, "sanne")]["uuid"], "lifecycle": "issued"}))
        # The certificates the company holds. F-gassen categorie 1 runs out on 30 November 2026, eight weeks after
        # today; the herhaling on 8 October is its renewal. OpenRegister computes expiryStatus from expiresAt.
        for p in ("tom", "youssef", "sanne"):
            story_credential(self.b, StoryAward(self.people[p], self.courses["FGAS-1"], AwardTerms("certificate", stamp(dt.date(2021, 11, 30), 10, 0), EXAM_COOLING), {
                "expiresAt": stamp(dt.date(2026, 11, 30), 23, 59), "source": "manual",
                "renewalEnrolmentId": self.enrolments[(412, p)]["uuid"], "lifecycle": "issued",
            }))
        story_credential(self.b, StoryAward(self.people["sanne"], self.courses["BRL6000"], AwardTerms("certificate", stamp(dt.date(2023, 3, 12), 10, 0), EXAM_COOLING), {
            "expiresAt": stamp(dt.date(2028, 3, 12), 23, 59), "source": "manual", "lifecycle": "issued",
        }))

    def add_booking_facts(self) -> None:
        """What each booking says to Linda, as EmployerBookingProjection writes it."""
        renewed = {c["renewalEnrolmentId"]: c for c in self.b.buckets["credential"] if c.get("renewalEnrolmentId")}
        trainers = {HENK: STORY_STAFF[HENK], FATIMA: STORY_STAFF[FATIMA]}
        cohorts = {c["uuid"]: c for c in self.b.buckets["cohort"]}
        for booking, course, sessions, rows in self.bookings:
            cohort = cohorts[booking["cohortId"]]
            facts = employer_booking_facts(Booking(booking, course, sessions, [(e, next(p for p in self.people.values() if p["uuid"] == e["learnerRef"])) for e in rows]),
                                           BookingContext(renewed, trainers.get(cohort["teacherIds"][0]), f"{self.location['name']}, {self.location['street']}"))
            booking.update(facts["booking"])
            for e in rows:
                e.update(facts["enrolments"][e["uuid"]])

    def add_invoices(self) -> None:
        """academy-invoices-on-the-portal T4: the board's two invoices on their bookings, and every booking's
        invoiceAttention as OpenRegister materialises it (past confirmation, and no invoice or an overdue one)."""
        for booking, _course, _sessions, _rows in self.bookings:
            number = int(str(booking["bookingNumber"]).rsplit("-", 1)[-1]) if booking.get("bookingNumber") else None
            if number in STORY_INVOICES:
                booking["invoiceRef"], booking["invoiceStatus"] = STORY_INVOICES[number]
            booking["invoiceAttention"] = invoice_attention(booking)

    def add_notices(self) -> None:
        """notices-name-their-sender-and-link-their-action T3: the four messages about Linda's enrolments on the
        Berichten board, with the sender line, the enrolment line and the link CourseNoticeStamp writes on save."""
        bookings = {b["bookingNumber"]: b for b, _course, _sessions, _rows in self.bookings}
        for number, staff, role, (day, hour, minute), subject, text in STORY_NOTICES:
            booking = bookings[number]
            name = STORY_STAFF[staff]
            self.b.add("course-notice", {
                "organisationRef": booking["organisationRef"], "bookingRef": booking["uuid"], "bookingNumber": number,
                "noticeSubject": subject, "noticeText": text, "senderName": name, "senderRole": role,
                "noticeAt": stamp(day, hour, minute), "senderLine": f"{name}, {role}",
                "aboutLine": f"inschrijving {number}", "aboutLink": f"/mijn/learniq/employerBookings/{booking['uuid']}",
            })

    def add_exam_registration(self) -> None:
        """exam-registration-and-certificate-issue: the registration list of the 8 October F-gassen exam with the
        examining body, as ExamRegistrationService writes it: one line per participant, Youssef's birth date missing
        and Linda's task for it. The list never carries a birth date or a place of birth."""
        required = ["fullName", "birthDate", "placeOfBirth"]
        enrolments = [self.enrolments[(412, key)] for key in ("tom", "youssef", "sanne")]
        lines = []
        for e in enrolments:
            p = next(p for p in self.people.values() if p["uuid"] == e["learnerRef"])
            missing = [f for f in required if not (f"{p.get('givenName', '')} {p.get('familyName', '')}".strip() if f == "fullName" else p.get(f))]
            task = e.get("openTask") if missing else None
            lines.append({
                "enrolmentId": e["uuid"], "learnerRef": p["uuid"], "learnerName": f"{p['givenName']} {p['familyName']}",
                "organisationRef": self.company["uuid"], "organisationName": self.company["name"], "contactName": self.company["contactName"],
                "missing": missing, "complete": not missing, "employerTask": task,
                "employerNotifiedAt": stamp(*STORY_EMPLOYER_TOLD) if task else None,
                "result": None, "resultBy": None, "credentialId": None,
            })
        lines.sort(key=lambda line: line["learnerName"])
        course = self.courses["FGAS-H"]
        self.b.add("exam-registration", {
            "cohortId": enrolments[0]["cohortId"], "courseId": course["uuid"], "courseName": course["name"],
            "examDate": dt.date(2026, 10, 8).isoformat(), "bodyName": EXAM_COOLING[0], "closesAt": stamp(*STORY_EXAM_CLOSES),
            "requiredFields": required, "lines": lines, "participantCount": len(lines),
            "completeCount": sum(1 for line in lines if line["complete"]), "lifecycle": "open",
        })


def build() -> dict:
    return TrainingYear().build()


class TrainingYear:
    """One run of the training institute set. The steps run in a fixed order and share one random
    generator, so every draw, and therefore the file, is the same on each run."""

    def __init__(self) -> None:
        self.rng = random.Random(20250901)
        self.b = Builder(IDENTITY)
        self.sched = Scheduler()

    def build(self) -> dict:
        self.add_institute_and_rooms()
        self.add_catalogue()
        self.add_package_imports()
        self.add_leadership_programme()
        self.add_prices()
        self.add_item_banks()
        self.add_people()
        self.spread_bookings()
        self.schedule_editions()
        self.fill_editions()
        self.run_editions()
        self.add_staff()
        self.add_cohorts()
        self.add_enrolments()
        self.add_intake()
        self.add_teacher_assignments()
        self.add_sessions()
        self.add_knowledge_tests()
        self.add_excuses_and_attendance()
        self.add_credentials()
        self.add_evaluations()
        self.strip_private_fields()
        return self.assemble()

    def add_institute_and_rooms(self) -> None:
        """The institute, its location and its rooms."""
        self.school = self.b.add("school", {"brin": "00X6", "name": INSTITUTE, "pedagogicalConcept": "other"})
        self.location = self.b.add("vestiging", {
            "schoolId": self.school["uuid"], "vestigingscode": "00X600", "onderwijslocatiecode": None,
            "name": "Praktijkhal Zuiddrecht", "street": "Energieweg 8", "postalCode": "0612 EW", "city": TOWN,
        })
        self.rooms = {key: self.b.add("room", dict(spec)) for key, spec in ROOMS.items()}

    def add_course(self, spec: dict, name: str, code: str, description: str, lifecycle: str) -> tuple[dict, list[dict]]:
        fields = {
            "code": code, "name": name, "name_nl": name, "description": description, "level": "corporate", "language": "nl",
            "tags": list(spec["tags"]), "mandatoryTraining": spec["mandatory"], "lifecycle": lifecycle,
        }
        if spec["regulation"]:
            fields["regulationSlug"] = spec["regulation"]
        course = self.b.add("course", fields)
        rows = []
        for order, (title, day, minutes, text) in enumerate(spec["lessons"], start=1):
            row = self.b.add("lesson", {
                "courseId": course["uuid"], "name": title, "order": order, "contentType": "text",
                "blocks": [{"blockId": "b1", "type": "richText", "order": 1, "text": text}],
                "durationMinutes": minutes, "learningObjectives": [text],
                "mandatoryTraining": spec["mandatory"], "lifecycle": "published" if lifecycle == "published" else "draft",
            })
            if spec["regulation"]:
                row["regulationSlug"] = spec["regulation"]
            row["_day"] = day
            rows.append(row)
        return course, rows

    def add_catalogue(self) -> None:
        """The course catalogue."""
        self.courses: dict[str, dict] = {}
        self.lessons: dict[str, list[dict]] = {}

        for spec in COURSES:
            self.courses[spec["key"]], self.lessons[spec["key"]] = self.add_course(spec, spec["name"], spec["key"] + "-2526", spec["description"], "published")
        for spec in COURSES:
            if spec["renewal"]:
                self.courses[spec["key"]]["renewalCourseSlug"] = self.courses[spec["renewal"]]["slug"]

        # Next year's versions, made by exporting this year's course and reading it back in.
        self.drafts = {}
        for key in ("BHV-B", "LG-B"):
            spec = BY_KEY[key]
            self.drafts[key] = self.add_course(
                spec, spec["name"] + " 2026-2027 (concept)", key + "-2627",
                "Concept voor 2026-2027, gemaakt door de cursus van 2025-2026 te exporteren en opnieuw in te lezen.", "draft",
            )

    def add_package_imports(self) -> None:
        """Course package imports and the export round trips."""
        spr, plan = self.lessons["SPR"], self.lessons["PLAN"]
        self.b.add("course-package-import-report", {
            "sourceFormat": "common-cartridge-1.3", "sourceFilename": "spreadsheets-gevorderd-partnerpakket.imscc",
            "courseId": self.courses["SPR"]["uuid"], "importedBy": QUALITY, "importedAt": stamp(dt.date(2025, 8, 19), 10, 12),
            "lifecycle": "partial", "resourcesTotal": 6, "resourcesImported": 4, "resourcesDegraded": 1, "resourcesDropped": 1,
            "entries": [
                *[{"resourceIdentifier": f"res-{i:02d}", "resourceType": "webcontent", "title": lesson["name"], "outcome": "imported",
                   "targetType": "lesson", "targetId": lesson["uuid"], "reason": None} for i, lesson in enumerate(spr, start=1)],
                {"resourceIdentifier": "res-05", "resourceType": "imswl_xmlv1p3", "title": "Naslag: functies op een rij", "outcome": "degraded",
                 "targetType": "lesson", "targetId": spr[0]["uuid"],
                 "reason": "Weblink omgezet naar een tekstblok in de les; het adres zelf is niet gecontroleerd."},
                {"resourceIdentifier": "res-06", "resourceType": "imsbasiclti_xmlv1p3", "title": "Oefenomgeving van de partner", "outcome": "dropped",
                 "targetType": None, "targetId": None,
                 "reason": "LTI-koppeling naar de oefenomgeving van de partner vraagt een eigen LTI-registratie en is niet overgenomen."},
            ],
        })
        self.b.add("course-package-import-report", {
            "sourceFormat": "moodle-backup", "sourceFilename": "effectief-plannen-oude-leeromgeving.mbz",
            "courseId": self.courses["PLAN"]["uuid"], "importedBy": QUALITY, "importedAt": stamp(dt.date(2025, 8, 20), 14, 5),
            "lifecycle": "succeeded", "resourcesTotal": len(plan), "resourcesImported": len(plan), "resourcesDegraded": 0, "resourcesDropped": 0,
            "entries": [{"resourceIdentifier": f"mod-page-{i}", "resourceType": "mod_page", "title": lesson["name"], "outcome": "imported",
                         "targetType": "lesson", "targetId": lesson["uuid"], "reason": None} for i, lesson in enumerate(plan, start=1)],
        })
        for day, (key, (draft, draft_lessons)) in zip((dt.date(2026, 6, 15), dt.date(2026, 6, 16)), self.drafts.items()):
            entries = [{"resourceIdentifier": "course", "resourceType": "course", "title": draft["name"], "outcome": "imported",
                        "targetType": "course", "targetId": draft["uuid"], "reason": None}]
            entries += [{"resourceIdentifier": f"lesson-{lesson['order']}", "resourceType": "lesson", "title": lesson["name"],
                         "outcome": "imported", "targetType": "lesson", "targetId": lesson["uuid"], "reason": None} for lesson in draft_lessons]
            self.b.add("course-package-import-report", {
                "sourceFormat": "scholiq-json", "sourceFilename": f"{key.lower()}-2025-2026.scholiq.json",
                "courseId": draft["uuid"], "importedBy": QUALITY, "importedAt": stamp(day, 11, 30), "lifecycle": "succeeded",
                "resourcesTotal": len(entries), "resourcesImported": len(entries), "resourcesDegraded": 0, "resourcesDropped": 0,
                "entries": entries,
            })

    def add_leadership_programme(self) -> None:
        """The leadership programme."""
        self.programme = self.b.add("programme", {
            "name": PROGRAMME["name"], "code": PROGRAMME["code"], "level": "corporate", "description": PROGRAMME["description"],
            "courseIds": [self.courses[key]["uuid"] for key, _days in PROGRAMME["modules"]], "lifecycle": "published",
        })
        for key, _days in PROGRAMME["modules"]:
            self.courses[key]["programmeIds"] = [self.programme["uuid"]]

    def add_prices(self) -> None:
        """The prices."""
        for spec in COURSES:
            if spec["price"] is None:
                continue
            self.b.add("fee-item", {
                "name": f"Deelname {spec['name']}", "description": "Prijs per deelnemer, inclusief lesmateriaal, lunch en certificaat.",
                "kind": "course-enrolment", "amount": float(spec["price"]), "currency": "EUR", "voluntary": False,
                "taxPosture": "education-exempt", "linkedCourseId": self.courses[spec["key"]]["uuid"], "academicYear": YEAR,
                "validFrom": FIRST_DAY.isoformat(), "validUntil": LAST_DAY.isoformat(), "lifecycle": "active",
            })
        self.b.add("fee-item", {
            "name": f"Deelname {PROGRAMME['name']}", "description": "Prijs per deelnemer voor alle drie de modules, inclusief intake en lesmateriaal.",
            "kind": "other", "amount": float(PROGRAMME["price"]), "currency": "EUR", "voluntary": False, "taxPosture": "education-exempt",
            "academicYear": YEAR, "validFrom": FIRST_DAY.isoformat(), "validUntil": LAST_DAY.isoformat(), "lifecycle": "active",
        })

    def add_item_banks(self) -> None:
        """The item banks and their items."""
        self.items: dict[str, list[dict]] = {}
        for family, (bank_name, subject, questions) in ITEMS.items():
            bank = self.b.add("item-bank", {"name": bank_name, "description": f"Kennisvragen voor de afsluitende toets, onderwerp {subject.lower()}.",
                                            "subject": subject, "itemIds": [], "lifecycle": "published"})
            self.items[family] = []
            for n, (question, options, correct) in enumerate(questions, start=1):
                item = self.b.add("item", {
                    "itemBankId": bank["uuid"], "title": f"{bank_name}, vraag {n}", "interactionType": "choice",
                    "qtiBody": qti(f"{family}-{n:02d}", f"{bank_name}, vraag {n}", question, options, correct),
                    "correctResponse": {"value": correct}, "maxScore": 1, "subjectTags": [family],
                    "difficulty": round(0.15 + 0.5 * self.rng.random(), 2), "lifecycle": "published",
                })
                item["_correct"] = correct
                self.items[family].append(item)
            bank["itemIds"] = [item["uuid"] for item in self.items[family]]

    def add_people(self) -> None:
        """The people."""
        self.used_names: set[str] = set()
        contacts: dict[str, dict] = {}
        self.participants: list[dict] = []
        for index, (company, size, units, contact, _demand) in enumerate(CLIENTS):
            if company:
                contacts[company] = self.b.add("learner-profile", {
                    "ncUserId": f"training-contactpersoon-{len(contacts) + 1:03d}", "givenName": contact[0], "familyName": contact[1],
                    "roles": ["manager"], "eduPersonAffiliation": ["affiliate"], "department": company,
                    "parentIds": [], "guardianRefs": [], "lifecycle": "active",
                })
                self.used_names.add(contact[1])
            for _ in range(size):
                female = self.rng.random() < 0.5
                self.participants.append({
                    "company": company, "client": index, "unit": self.rng.choice(units) if units else None,
                    "given": self.rng.choice(ADULT_F if female else ADULT_M), "family": surname(self.rng, self.used_names),
                    "birth": dt.date(1962, 1, 1) + dt.timedelta(days=self.rng.randrange(365 * 43)),
                    "ability": self.rng.gauss(0, 1), "load": 0,
                })
        for n, p in enumerate(self.participants, start=1):
            p["nc"] = f"training-deelnemer-{n:03d}"
            p["contact"] = contacts.get(p["company"])
            p["profile"] = self.b.add("learner-profile", {
                "ncUserId": p["nc"], "givenName": p["given"], "familyName": p["family"], "birthDate": p["birth"].isoformat(),
                "schoolId": self.school["uuid"], "roles": ["learner"], "eduPersonAffiliation": ["affiliate"],
                "managerId": p["contact"]["ncUserId"] if p["contact"] else None,
                "department": f"{p['company']}/{p['unit']}" if p["company"] else "Particulier",
                "parentIds": [], "guardianRefs": [], "lifecycle": "active",
            })

    def spread_bookings(self) -> None:
        """Who follows what: each client spreads its bookings over its staff."""
        self.demand: dict[str, list[dict]] = {key: [] for key in list(BY_KEY) + ["LG"]}
        for index, (_company, _size, _units, _contact, wanted) in enumerate(CLIENTS):
            staff_of = [p for p in self.participants if p["client"] == index]
            for key, count in wanted.items():
                taken = {id(p) for p in self.demand[key]}
                exclude = {id(p) for p in self.demand["BHV-H"]} if key == "BHV-B" else {id(p) for p in self.demand["BHV-B"]} if key == "BHV-H" else set()
                pool = [p for p in staff_of if id(p) not in taken and id(p) not in exclude]
                pool.sort(key=lambda p: (p["load"], self.rng.random()))
                for p in pool[:count]:
                    self.demand[key].append(p)
                    p["load"] += 3 if key == "LG" else 1

    def first_of(self, edition: dict) -> dt.date:
        return edition["days"][0]

    def schedule_editions(self) -> None:
        """The schedule: the programme first, then every open edition."""
        self.editions: list[dict] = []
        self.cohort_rows: list[tuple[dict, dict]] = []
        for start_index, first in enumerate(PROGRAMME["starts"]):
            day = first
            prog_days: list[tuple[str, dt.date]] = []
            for key, count in PROGRAMME["modules"]:
                for _ in range(count):
                    while not open_day(day):
                        day += dt.timedelta(days=14)
                    prog_days.append((key, day))
                    day += dt.timedelta(days=14)
            last = prog_days[-1][1]
            cohort = {"programme": True, "first": first, "last": last, "start_index": start_index,
                      "name": f"{PROGRAMME['name']}, start {MAAND[first.month - 1]} {first.year}",
                      "period": f"{MAAND[first.month - 1].capitalize()} tot {MAAND[last.month - 1]} {last.year}"}
            for key, _count in PROGRAMME["modules"]:
                course = BY_KEY[key]
                days = [d for k, d in prog_days if k == key]
                trainer = PROGRAMME["trainer"][key]
                slots = self.sched.slots_of(course, days)
                resources = [trainer, "room:" + course["room"]]
                if not self.sched.free(slots, resources):
                    raise RuntimeError(f"programme day taken: {key} {days}")
                self.sched.book(slots, resources)
                self.editions.append({"course": course, "cohort": cohort, "days": days, "trainer": trainer, "participants": [],
                                      "rebooked": [], "programme": True})
            self.cohort_rows.append((cohort, {}))
        for spec in COURSES:
            for n, (year, month) in enumerate(spec["months"]):
                trainer = spec["trainers"][n % len(spec["trainers"])]
                days = self.sched.place(spec, year, month, trainer)
                cohort = {"programme": False, "first": days[0], "last": days[-1],
                          "name": f"{spec['name']}, {MAAND[days[0].month - 1]} {days[0].year}",
                          "period": f"{MAAND[days[0].month - 1].capitalize()} {days[0].year}"}
                self.editions.append({"course": spec, "cohort": cohort, "days": days, "trainer": trainer, "participants": [],
                                      "rebooked": [], "programme": False})
                self.cohort_rows.append((cohort, {}))

        # A storm cancels the January VCA day; it was held one week later.
        self.storm = next(e for e in self.editions if e["course"]["key"] == "VCA-B" and e["days"][0].month == 1)
        self.storm_day = self.storm["days"][0] - dt.timedelta(days=7)
        storm_slots = self.sched.slots_of(self.storm["course"], [self.storm_day])
        if not (open_day(self.storm_day) and self.sched.free(storm_slots, [self.storm["trainer"], "room:" + self.storm["course"]["room"]])):
            raise RuntimeError("the storm story needs a free day a week before the January VCA edition")
        self.sched.book(storm_slots, [self.storm["trainer"], "room:" + self.storm["course"]["room"]])
        self.storm["cancelled_day"] = self.storm_day
        # The trainer of the January BHV basis is ill on day 1; the other BHV trainer steps in.
        self.sick = next(e for e in self.editions if e["course"]["key"] == "BHV-B" and e["days"][0].month == 1)
        stand_in = next(t for t in self.sick["course"]["trainers"] if t != self.sick["trainer"])
        sick_slots = self.sched.slots_of(self.sick["course"], self.sick["days"][:1])
        if not self.sched.free(sick_slots, [stand_in]):
            raise RuntimeError("the stand-in trainer is not free on day 1 of the January BHV basis")
        self.sched.book(sick_slots, [stand_in])
        self.sick["substitute"] = stand_in

    def fill_editions(self) -> None:
        """Fill the editions: a company's people sit together."""
        self.by_course: dict[str, list[dict]] = {}
        for e in self.editions:
            self.by_course.setdefault(e["course"]["key"] if not e["programme"] else "LG:" + e["course"]["key"], []).append(e)
        for key, people in self.demand.items():
            if key == "LG" or not people:
                continue
            eds = sorted(self.by_course.get(key, []), key=self.first_of)
            order = sorted(range(len(CLIENTS)), key=lambda _i: self.rng.random())
            queue = [p for i in order for p in people if p["client"] == i]
            base, extra = divmod(len(queue), len(eds))
            at = 0
            for n, e in enumerate(eds):
                take = min(base + (1 if n < extra else 0), e["course"]["max"] - 1)
                e["participants"] = queue[at:at + take]
                at += take
            if at != len(queue):
                raise RuntimeError(f"{key}: {len(queue) - at} people do not fit")
        lg = self.demand["LG"]
        self.rng.shuffle(lg)
        self.lg_cohorts = [lg[:12], lg[12:24]]
        for e in self.editions:
            if e["programme"]:
                e["participants"] = list(self.lg_cohorts[e["cohort"]["start_index"]])

    def run_editions(self) -> None:
        """The year, edition by edition."""
        self.enrolment_rows: list[dict] = []
        self.marks: list[dict] = []
        self.tests: list[dict] = []
        for e in sorted(self.editions, key=lambda e: (self.first_of(e), e["course"]["key"])):
            course = e["course"]
            slots = self.sched.slots_of(course, e["days"])
            for p in e["participants"]:
                self.enrolment_rows.append(self.follow_edition(e, course, slots, p))

    def follow_edition(self, e: dict, course: dict, slots: list, p: dict) -> dict:
        """One participant's days in an edition: the attendance marks, and the enrolment row with its outcome."""
        forced = any(p is r for r in e["rebooked"])
        day_state = {}
        for d in e["days"]:
            r = self.rng.random()
            day_state[d] = "present" if forced or r >= 0.027 else ("ill" if r < 0.022 else "noshow")
        own = [self.slot_mark(p, e, course, slot, day_state[slot[0]]) for slot in slots]
        self.marks.extend(own)
        attended = sum(1 for m in own if m["status"] in ("present", "late", "left-early"))
        eligible = attended == len(own) if course["full"] else attended / len(own) >= course.get("min_ratio", 0.75)
        row = {"p": p, "edition": e, "rebooked": forced, "status": "completed", "reason": None, "tests": []}
        if not eligible:
            self.withdraw(row, day_state)
        elif course["exam"]:
            self.sit_knowledge_test(row)
        return row

    def slot_mark(self, p: dict, e: dict, course: dict, slot: tuple, state: str) -> dict:
        """A participant's attendance in one part of a training day."""
        d, part = slot
        length = minutes_of(course, part)
        first_part = (course["half"] is not None) or part == "ochtend"
        last_part = (course["half"] is not None) or part == "middag"
        if state == "ill":
            mark = ("absent-excused", "Ziek gemeld", None)
        elif state == "noshow":
            mark = ("absent-unexcused", "Niet verschenen en niet afgemeld", None)
        elif first_part and self.rng.random() < 0.04:
            late = self.rng.choice([5, 10, 15, 20])
            mark = ("late", self.rng.choice(["Vertraging in het openbaar vervoer", "File op de snelweg", "Parkeerplaats gezocht"]), length - late)
        elif last_part and self.rng.random() < 0.012:
            early = self.rng.choice([30, 45, 60])
            mark = ("left-early", self.rng.choice(["Afspraak bij de huisarts", "Kind ophalen van de opvang", "Dringend terug naar het werk"]), length - early)
        else:
            mark = ("present", None, length)
        return {"p": p, "edition": e, "slot": (d, part), "status": mark[0], "reason": mark[1], "minutes": mark[2]}

    def withdraw(self, row: dict, day_state: dict) -> None:
        """Withdraws a participant who missed too much, rebooked onto a later edition with a free place if there is one."""
        p, e = row["p"], row["edition"]
        course = e["course"]
        row["status"] = "withdrawn"
        why = "Ziek tijdens de training" if any(v == "ill" for v in day_state.values()) else "Niet verschenen zonder afmelding"
        later = None
        if not e["programme"]:
            later = next((x for x in sorted(self.by_course[course["key"]], key=self.first_of)
                          if self.first_of(x) > e["days"][-1] and len(x["participants"]) < course["max"]), None)
        if later is not None:
            later["participants"].append(p)
            later["rebooked"].append(p)
            row["reason"] = f"{why}; omgeboekt naar de editie van {later['days'][0].day} {MAAND[later['days'][0].month - 1]} {later['days'][0].year}."
        elif e["programme"]:
            row["reason"] = f"{why}; de module wordt ingehaald in de volgende leergang."
        else:
            row["reason"] = f"{why}; dit jaar is er geen latere editie met plaats."

    def sit_knowledge_test(self, row: dict) -> None:
        """The knowledge test, with one resit; a participant who fails both has failed the course."""
        p, e = row["p"], row["edition"]
        family, count, pass_mark, _minutes = EXAMS[e["course"]["exam"]]
        for attempt in (1, 2):
            answers = []
            for item in self.items[family][:count]:
                chance = 1 / (1 + pow(2.718281828, -(1.6 + 0.9 * p["ability"] + 0.5 * attempt - 3 * (item["difficulty"] - 0.4))))
                answers.append((item, self.rng.random() < chance))
            score = sum(1 for _i, ok in answers if ok)
            test = {"p": p, "edition": e, "attempt": attempt, "answers": answers, "score": score, "passed": score >= pass_mark}
            self.tests.append(test)
            row["tests"].append(test)
            if test["passed"]:
                break
        if not row["tests"][-1]["passed"]:
            row["status"] = "failed"
            row["reason"] = "Kennistoets twee keer niet gehaald."

    def add_staff(self) -> None:
        """The staff, derived from the timetable."""
        teaching_days: dict[str, set[int]] = {}
        for (d, _part), used in self.sched.busy.items():
            for resource in used:
                if resource.startswith("training-trainer-"):
                    teaching_days.setdefault(resource, set()).add(d.weekday())
        self.b.add("staff", {"ncUserId": "training-directeur-01", "roles": ["administrator"], "qualifications": ["directeur"], "workingDays": WEEKDAYS})
        self.b.add("staff", {"ncUserId": PLANNER, "roles": ["coordinator"], "qualifications": ["opleidingsplanner"], "workingDays": WEEKDAYS})
        self.b.add("staff", {"ncUserId": QUALITY, "roles": ["coordinator"], "qualifications": ["kwaliteitszorg", "examencommissie"],
                             "workingDays": ["monday", "tuesday", "thursday"]})
        self.b.add("staff", {"ncUserId": "training-administratie-01", "roles": ["administrator", "support-staff"], "qualifications": ["cursusadministratie"],
                             "workingDays": WEEKDAYS[:4]})
        for trainer, quals in TRAINERS.items():
            self.b.add("staff", {"ncUserId": trainer, "roles": ["teacher"], "qualifications": quals,
                                 "workingDays": [WEEKDAYS[i] for i in sorted(teaching_days.get(trainer, set()))]})

    def add_cohorts(self) -> None:
        """The cohorts."""
        for cohort, _unused in self.cohort_rows:
            eds = [e for e in self.editions if e["cohort"] is cohort]
            learners: list[str] = []
            for e in eds:
                for p in e["participants"]:
                    if p["nc"] not in learners:
                        learners.append(p["nc"])
            teachers = []
            for e in eds:
                for t in [e["trainer"]] + ([e["substitute"]] if e.get("substitute") else []):
                    if t not in teachers:
                        teachers.append(t)
            notes = None
            if self.storm in eds:
                notes = f"De eerste lesdag op {self.storm_day.day} {MAAND[self.storm_day.month - 1]} is vervallen door code oranje; de training is een week later gegeven."
            if self.sick in eds:
                notes = "Op dag 1 was de vaste trainer ziek; een collega-instructeur heeft de dag overgenomen."
            if eds[0]["course"]["room"] == "online":
                notes = "Online training in het online klaslokaal."
            fields = {
                "name": cohort["name"], "period": cohort["period"], "academicYear": YEAR, "teacherIds": teachers,
                "learnerIds": learners, "lifecycle": "completed", "locationId": self.location["uuid"], "notes": notes, "kind": "teaching",
            }
            if cohort["programme"]:
                fields["programmeId"] = self.programme["uuid"]
            else:
                fields["courseId"] = self.courses[eds[0]["course"]["key"]]["uuid"]
            cohort["row"] = self.b.add("cohort", fields)

    def add_enrolments(self) -> None:
        """The enrolments."""
        self.renewal_of: dict[int, dict] = {}
        for row in sorted(self.enrolment_rows, key=lambda r: (self.first_of(r["edition"]), r["edition"]["course"]["key"], r["p"]["nc"])):
            p, e = row["p"], row["edition"]
            course = e["course"]
            if e["programme"]:
                source = "admission"
            elif course["key"] == "BHV-H" and not row["rebooked"]:
                source = "credential-renewal"
            elif p["company"]:
                source = "hr"
            else:
                source = "self"
            fields = {
                "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "courseId": self.courses[course["key"]]["uuid"], "source": source,
                "mandatory": bool(course["mandatory"] and p["company"]), "managerId": p["contact"]["ncUserId"] if p["contact"] else None,
                "cohortId": e["cohort"]["row"]["uuid"], "lifecycle": row["status"], "locationId": self.location["uuid"],
            }
            if course["regulation"]:
                fields["regulationSlug"] = course["regulation"]
            if row["reason"]:
                fields["reason"] = row["reason"]
            if source == "credential-renewal":
                # The old certificate expired a few weeks before this edition; the renewal was booked on expiry.
                expired = self.first_of(e) - dt.timedelta(days=self.rng.randint(10, 40))
                row["old_expiry"] = expired
                fields["dueDate"] = (expired + dt.timedelta(days=90)).isoformat()
            row["obj"] = self.b.add("enrolment", fields)
            if source == "credential-renewal":
                self.renewal_of[id(p)] = row

    def applicant(self, application: Application, **extra) -> dict:
        person = application.person
        fields = {
            "applicantGivenName": person.given, "applicantFamilyName": person.family, "applicantBirthDate": person.birth.isoformat(),
            "priorSchool": self.rng.choice(PRIOR_EDUCATION), "admissionsRoundId": application.round["uuid"], "programmeId": self.programme["uuid"],
            "submittedAuthLevel": "basic", "submittedAt": stamp(application.submitted, self.rng.randint(8, 21), self.rng.choice([5, 20, 35, 50])),
            "lifecycle": application.lifecycle,
        }
        fields.update(extra)
        return self.b.add("admission", fields)

    def stranger(self, female: bool) -> Applicant:
        """An applicant who is not one of the set's learners, with a drawn name and birth date."""
        return Applicant(self.rng.choice(ADULT_F if female else ADULT_M), surname(self.rng, self.used_names),
                         dt.date(1970, 1, 1) + dt.timedelta(days=self.rng.randrange(365 * 30)))

    def intake(self, submitted: dt.date) -> dict:
        day = next_office_day(submitted + dt.timedelta(days=self.rng.randint(3, 7)))
        return {"intakeScheduledAt": stamp(day, self.rng.choice([10, 11, 14, 15]), 0), "intakeConductedBy": "training-trainer-05",
                "intakeCompleted": True, "_day": day}

    def add_intake(self) -> None:
        """Intake rounds, applications and the waiting list."""
        rounds = []
        for first, deadline, lifecycle, year in ((PROGRAMME["starts"][0], dt.date(2025, 8, 29), "closed", YEAR),
                                                 (PROGRAMME["starts"][1], dt.date(2026, 1, 23), "closed", YEAR),
                                                 (dt.date(2026, 9, 8), dt.date(2026, 8, 28), "open", "2026-2027")):
            rounds.append(self.b.add("admissions-round", {
                "name": f"{PROGRAMME['name']}, start {MAAND[first.month - 1]} {first.year}", "kind": "generic",
                "programmeId": self.programme["uuid"], "level": "corporate", "academicYear": year,
                "applicationDeadline": deadline.isoformat(), "mandatoryIntake": True, "capacity": 12, "lifecycle": lifecycle,
            }))

        lg_rows = {id(r["p"]): [] for r in self.enrolment_rows if r["edition"]["programme"]}
        for r in self.enrolment_rows:
            if r["edition"]["programme"]:
                lg_rows[id(r["p"])].append(r)
        notes_ok = ["Wil groeien van teamleider naar afdelingshoofd; motivatie helder.", "Net leidinggevende geworden; zoekt houvast bij lastige gesprekken.",
                    "Heeft al ervaring als projectleider; leergang sluit goed aan.", "Werkgever steunt de aanmelding; doelen voor het eerste jaar besproken."]
        moved = self.lg_cohorts[1][:2]
        for start_index, round_obj in enumerate(rounds[:2]):
            deadline = dt.date.fromisoformat(round_obj["applicationDeadline"])
            people = self.lg_cohorts[start_index]
            if start_index == 0:
                people = people + moved
            for n, p in enumerate(people):
                submitted = deadline - dt.timedelta(days=self.rng.randint(4, 11) if start_index == 0 else self.rng.randint(5, 40))
                meet = self.intake(submitted)
                decided = next_office_day(meet["_day"] + dt.timedelta(days=2))
                if start_index == 0 and any(p is m for m in moved):
                    self.applicant(Application(round_obj, Applicant(p["given"], p["family"], p["birth"]), submitted, "withdrawn"),
                                   intakeScheduledAt=meet["intakeScheduledAt"], intakeConductedBy=meet["intakeConductedBy"], intakeCompleted=True,
                                   intakeNotes="Geschikt; de groep is vol.", decisionType="waitlisted",
                                   decisionReason="Groep vol; doorgeschoven naar de start in februari 2026.", decidedBy=PLANNER, decidedAt=stamp(decided, 16, 0))
                    continue
                converted = [r["obj"]["uuid"] for r in sorted(lg_rows[id(p)], key=lambda r: self.first_of(r["edition"]))]
                self.applicant(Application(round_obj, Applicant(p["given"], p["family"], p["birth"]), submitted, "converted"),
                               intakeScheduledAt=meet["intakeScheduledAt"], intakeConductedBy=meet["intakeConductedBy"], intakeCompleted=True,
                               intakeNotes=self.rng.choice(notes_ok), decisionType="placed", decidedBy=PLANNER, decidedAt=stamp(decided, 16, 0),
                               convertedLearnerProfileId=p["profile"]["uuid"], convertedEnrolmentIds=converted)
            if start_index == 1:
                for _ in range(3):
                    submitted = deadline - dt.timedelta(days=self.rng.randint(1, 10))
                    meet = self.intake(submitted)
                    decided = next_office_day(meet["_day"] + dt.timedelta(days=2))
                    female = self.rng.random() < 0.5
                    self.applicant(Application(round_obj, self.stranger(female), submitted, "waitlisted"),
                                   intakeScheduledAt=meet["intakeScheduledAt"], intakeConductedBy=meet["intakeConductedBy"], intakeCompleted=True,
                                   intakeNotes="Geschikt; wacht op een plek.", decisionType="waitlisted",
                                   decisionReason="Groep vol; eerste keus voor de start in september 2026.", decidedBy=PLANNER, decidedAt=stamp(decided, 16, 0))
                female = self.rng.random() < 0.5
                self.applicant(Application(round_obj, self.stranger(female), deadline - dt.timedelta(days=20), "withdrawn"),
                               decisionReason="Zelf afgemeld voor het intakegesprek: andere functie aangenomen.")
        for n in range(4):
            submitted = dt.date(2026, 6, 1) + dt.timedelta(days=self.rng.randint(0, 25))
            female = self.rng.random() < 0.5
            extra = {}
            lifecycle = "submitted"
            if n < 2:
                lifecycle = "intake-scheduled"
                extra = {"intakeScheduledAt": stamp(next_office_day(min(submitted + dt.timedelta(days=7), dt.date(2026, 7, 9))), 14, 0),
                         "intakeConductedBy": "training-trainer-05"}
            self.applicant(Application(rounds[2], self.stranger(female), submitted, lifecycle), **extra)

    def add_teacher_assignments(self) -> None:
        """Who teaches what, per cohort."""
        for e in self.editions:
            self.b.add("subjectteacherassignment", {"cohortId": e["cohort"]["row"]["uuid"], "courseId": self.courses[e["course"]["key"]]["uuid"],
                                                    "teacherId": e["trainer"]})

    def trainer_on(self, e: dict, d: dt.date) -> str:
        return e["substitute"] if e.get("substitute") and d == e["days"][0] else e["trainer"]

    def add_sessions(self) -> None:
        """The sessions."""
        planned = []
        for e in self.editions:
            course = e["course"]
            for index, (d, part) in enumerate(self.sched.slots_of(course, e["days"])):
                planned.append((d, part, e, False))
            if e.get("cancelled_day"):
                for part in ("ochtend", "middag"):
                    planned.append((e["cancelled_day"], part, e, True))
        planned.sort(key=lambda x: (x[0], x[1] != "ochtend", x[2]["course"]["key"]))
        self.session_of: dict[tuple[int, dt.date, str], dict] = {}
        for d, part, e, cancelled in planned:
            course = e["course"]
            (h1, m1), (h2, m2) = slot_times(course, part)
            day_number = (e["days"].index(d) + 1) if d in e["days"] else 1
            lesson = next((row for row in self.lessons[course["key"]] if row["_day"] == day_number), None)
            when = f"{d.day} {MAAND[d.month - 1]} {d.year}"
            if course["half"]:
                title = f"{course['name']} ({when})"
            elif course["days"] == 1:
                title = f"{course['name']}, {part} ({when})"
            else:
                title = f"{course['name']}, dag {day_number} {part} ({when})"
            if e["programme"]:
                title = f"{PROGRAMME['name']}: {title}"
            fields = {
                "cohortId": e["cohort"]["row"]["uuid"], "courseId": self.courses[course["key"]]["uuid"],
                "lessonId": lesson["uuid"] if lesson else None, "title": title,
                "startsAt": stamp(d, h1, m1), "endsAt": stamp(d, h2, m2), "location": ROOMS[course["room"]]["name"],
                "roomId": self.rooms[course["room"]]["uuid"], "lifecycle": "cancelled" if cancelled else "completed",
            }
            learners = [p["nc"] for p in e["participants"] if not any(p is r for r in e["rebooked"])]
            if cancelled:
                fields.update({"changeReasonKind": "other", "changeReason": "Code oranje voor zware storm; de training is een week later gegeven.",
                               "affectedLearnerIds": learners, "changedAt": stamp(d - dt.timedelta(days=1), 17, 0)})
            elif e.get("substitute") and d == e["days"][0]:
                fields.update({"substituteTeacherId": e["substitute"], "changeReasonKind": "teacher-absence",
                               "changeReason": "De vaste trainer is ziek; een collega-instructeur neemt de dag over.",
                               "affectedLearnerIds": learners, "changedAt": stamp(d, 7, 45)})
            row = self.b.add("session", fields)
            if not cancelled:
                self.session_of[(id(e), d, part)] = row

    def add_knowledge_tests(self) -> None:
        """The knowledge tests."""
        exam_of: dict[int, dict] = {}
        for e in sorted(self.editions, key=self.first_of):
            course = e["course"]
            if not course["exam"]:
                continue
            family, count, pass_mark, minutes = EXAMS[course["exam"]]
            last_day = e["days"][-1]
            last = self.session_of[(id(e), last_day, "middag")]
            until = min(last_day + dt.timedelta(days=14), LAST_DAY)
            exam_of[id(e)] = self.b.add("exam", {
                "title": f"Kennistoets {course['name']}, {MAAND[e['days'][0].month - 1]} {e['days'][0].year}",
                "description": f"{count} meerkeuzevragen; geslaagd vanaf {pass_mark} goed. Een herkansing binnen twee weken.",
                "courseId": self.courses[course["key"]]["uuid"], "sessionId": last["uuid"], "cohortId": e["cohort"]["row"]["uuid"],
                "itemRefs": [{"itemId": item["uuid"], "points": 1} for item in self.items[family][:count]], "itemSelectionMode": "fixed",
                "shuffleItemOrder": True, "shuffleAnswerOptions": True, "scoringScheme": "passMark", "passMark": pass_mark,
                "timeLimitMinutes": minutes, "maxAttempts": 2, "keepScore": "best",
                "availableFrom": stamp(last_day, 15, 30), "availableUntil": stamp(until, 17, 0), "lifecycle": "closed",
            })
            e["exam_until"] = until
        for test in sorted(self.tests, key=lambda t: (self.first_of(t["edition"]), t["attempt"], t["p"]["nc"])):
            e = test["edition"]
            last_day = e["days"][-1]
            if test["attempt"] == 1:
                day, start = last_day, (15, 30)
            else:
                day = last_day + dt.timedelta(days=7)
                while not office_day(day):
                    day += dt.timedelta(days=1)
                if day > e["exam_until"]:
                    day = e["exam_until"]
                    while not office_day(day):
                        day -= dt.timedelta(days=1)
                start = (10, 0)
            took = self.rng.randint(12, EXAMS[e["course"]["exam"]][3] - 2)
            responses = []
            for item, ok in test["answers"]:
                wrong = self.rng.choice([x for x in "ABC" if x != item["_correct"]])
                responses.append({"itemId": item["uuid"], "response": {"value": item["_correct"] if ok else wrong}, "autoScore": 1.0 if ok else 0.0})
            test["obj"] = self.b.add("assessment-result", {
                "assessmentId": exam_of[id(e)]["uuid"], "learnerId": test["p"]["nc"], "attemptNumber": test["attempt"], "responses": responses,
                "startedAt": stamp(day, *start), "submittedAt": stamp(day, start[0], start[1] + took) if start[1] + took < 60
                else stamp(day, start[0] + 1, start[1] + took - 60), "lifecycle": "graded",
            })
            test["day"] = day

    def add_excuses_and_attendance(self) -> None:
        """Excuses and attendance."""
        excuse_of: dict[tuple[str, dt.date], dict] = {}
        for m in sorted(self.marks, key=lambda m: (m["slot"][0], m["p"]["nc"])):
            d = m["slot"][0]
            if m["status"] != "absent-excused" or (m["p"]["nc"], d) in excuse_of:
                continue
            p = m["p"]
            by_contact = p["contact"] is not None and self.rng.random() < 0.3
            submitter = p["contact"] if by_contact else p["profile"]
            excuse_of[(p["nc"], d)] = self.b.add("excuse-request", {
                "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "submittedBy": submitter["ncUserId"], "submittedByRef": submitter["uuid"],
                "dateFrom": d.isoformat(), "dateTo": d.isoformat(), "reason": self.rng.choice(["Griep", "Koorts", "Migraine", "Rugklachten", "Buikgriep"]),
                "reasonKind": "illness", "submittedAuthLevel": "basic", "decidedBy": PLANNER, "decidedAt": stamp(d, 8, 45),
                "decisionNote": None, "lifecycle": "approved",
            })
        for m in sorted(self.marks, key=lambda m: (m["slot"][0], m["slot"][1] != "ochtend", m["edition"]["course"]["key"], m["p"]["nc"])):
            e, (d, part), p = m["edition"], m["slot"], m["p"]
            session = self.session_of[(id(e), d, part)]
            (h1, m1), _end = slot_times(e["course"], part)
            marked = h1 * 60 + m1 + (25 if m["status"] == "late" else 10)
            self.b.add("attendance-record", {
                "sessionId": session["uuid"], "learnerId": p["nc"], "learnerRef": p["profile"]["uuid"], "cohortId": e["cohort"]["row"]["uuid"],
                "status": m["status"], "minutesAttended": m["minutes"], "markedBy": self.trainer_on(e, d), "markedAt": stamp(d, marked // 60, marked % 60),
                "reason": m["reason"], "excuseRequestId": excuse_of[(p["nc"], d)]["uuid"] if m["status"] == "absent-excused" else None,
            })

    def credential(self, p: dict, course_key: str, issued: dt.datetime | dt.date, fields: dict) -> dict:
        spec = BY_KEY[course_key]
        obj = self.b.add("credential", {
            # learnerId is the LearnerProfile uuid; learnerUserId its Nextcloud user id, the read rule's key.
            "learnerId": p["profile"]["uuid"], "learnerUserId": p["profile"]["ncUserId"],
            "courseId": self.courses[course_key]["uuid"], "kind": spec["credential"],
            "issuedAt": issued, "issuerDid": ISSUER_DID, "signature": "", "openbadges3Payload": {}, "issuedBy": INSTITUTE,
            **fields,
        })
        obj["signature"] = f"voorbeeld.{obj['slug']}.niet-geldig"
        obj["verificationUrl"] = f"https://{DOMAIN}/verify/{obj['uuid']}"
        obj["openbadges3Payload"] = {
            "@context": ["https://www.w3.org/ns/credentials/v2", "https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json"],
            "id": f"urn:uuid:{obj['uuid']}", "type": ["VerifiableCredential", "OpenBadgeCredential"],
            "issuer": {"id": ISSUER_DID, "type": ["Profile"], "name": INSTITUTE}, "validFrom": obj["issuedAt"],
            "credentialSubject": {"type": ["AchievementSubject"], "achievement": {
                "id": f"https://{DOMAIN}/achievements/{course_key.lower()}", "type": ["Achievement"], "name": spec["name"],
                "description": spec["description"]}},
        }
        if obj.get("expiresAt"):
            obj["openbadges3Payload"]["validUntil"] = obj["expiresAt"]
        return obj

    def add_credentials(self) -> None:
        """Attestations and certificates."""
        issued_rows = [r for r in self.enrolment_rows if r["status"] == "completed"]
        issued_rows.sort(key=lambda r: (r["edition"]["days"][-1], r["edition"]["course"]["key"], r["p"]["nc"]))
        for row in issued_rows:
            e, p, course = row["edition"], row["p"], row["edition"]["course"]
            if not course["regulation"]:
                continue
            best = max((t["score"] for t in row["tests"]), default=None)
            fields = {
                "learnerId": p["nc"], "lessonId": self.lessons[course["key"]][-1]["uuid"], "courseId": self.courses[course["key"]]["uuid"],
                "regulationSlug": course["regulation"],
                "actorIp": f"198.51.100.{10 + int(p['nc'][-3:]) % 200}" if course["room"] == "online" else "192.0.2.24",
                "signature": f"voorbeeld-hmac-{len(self.b.buckets['attestation']) + 1:06d}-niet-geldig", "signingKeyId": "voorbeeld-sleutel-2025",
                "lifecycle": "signed",
            }
            if best is not None:
                fields["score"] = float(best)
            self.b.add("attestation", fields)

        # Last year's BHV certificates, migrated from the old learning environment, expired and renewed this year.
        for row in sorted(self.renewal_of.values(), key=lambda r: (r["old_expiry"], r["p"]["nc"])):
            expired = row["old_expiry"]
            issued = add_months(expired, -12)
            self.credential(row["p"], self.rng.choice(["BHV-B", "BHV-H"]), stamp(issued, 10, 0), {
                "expiresAt": stamp(expired, 10, 0), "source": "migrated", "regulationSlug": "ARBOWET-BHV",
                "renewalEnrolmentId": row["obj"]["uuid"], "lifecycle": "expired",
            })
        for row in issued_rows:
            e, p, course = row["edition"], row["p"], row["edition"]["course"]
            done = row["tests"][-1]["day"] if row["tests"] else e["days"][-1]
            issued = next_office_day(done + dt.timedelta(days=2))
            fields = {"source": "auto", "enrolmentId": row["obj"]["uuid"], "lifecycle": "issued"}
            if course["validity"]:
                fields["expiresAt"] = stamp(add_months(issued, course["validity"]), 10, 0)
            if course["regulation"]:
                fields["regulationSlug"] = course["regulation"]
            row["credential"] = self.credential(p, course["key"], stamp(issued, 10, 0), fields)

    def quarter_of(self, day: dt.date) -> int:
        return next(i for i, (_label, start, end) in enumerate(QUARTERS) if start <= day <= end)

    def add_evaluations(self) -> None:
        """Course evaluations and what they led to."""
        self.campaigns = []
        for index, (label, start, end) in enumerate(QUARTERS):
            eds = [e for e in self.editions if self.quarter_of(e["days"][-1]) == index]
            closes = min(end + dt.timedelta(days=21), LAST_DAY)
            self.campaigns.append(self.b.add("evaluation-campaign", {
                "name": f"Cursusevaluatie {label.lower()} {YEAR}", "closesAt": stamp(closes, 23, 59),
                "courseIds": list(dict.fromkeys(self.courses[e["course"]["key"]]["uuid"] for e in eds)),
                "cohortIds": list(dict.fromkeys(e["cohort"]["row"]["uuid"] for e in eds)), "academicYear": YEAR, "period": label,
                "instrumentKind": "built-in",
                "questions": [{"questionId": q, "text": {"nl": nl, "en": en}, "kind": kind, "required": kind != "free-text"}
                              for q, nl, en, kind in EVALUATION_QUESTIONS],
                "anonymityPolicy": "fully-anonymous", "reminderSchedule": {"enabled": True, "leadDays": 5}, "lifecycle": "closed",
            }))
            self.campaigns[-1]["_closes"] = closes
        self.after_action: set[tuple[str, int]] = set()
        for key, _q, target, _state, _f, _a in IMPROVEMENTS:
            t = [label for label, _s, _e in QUARTERS].index(target)
            for later in range(t, len(QUARTERS)):
                self.after_action.add((key, later))
        self.invite_to_evaluations()
        self.add_evaluation_responses()
        self.add_quality_scores()
        self.add_improvement_actions()
        self.stamp_learner_group_labels()

    def invite_to_evaluations(self) -> None:
        """An evaluation invitation per participant who finished a course; about two in three answer."""
        self.invited = [r for r in self.enrolment_rows if r["status"] in ("completed", "failed")]
        self.invited.sort(key=lambda r: (r["edition"]["days"][-1], r["edition"]["course"]["key"], r["p"]["nc"]))
        self.responses = []
        for row in self.invited:
            e, p, course = row["edition"], row["p"], row["edition"]["course"]
            q = self.quarter_of(e["days"][-1])
            campaign = self.campaigns[q]
            answered = self.rng.random() < 0.68
            when = None
            if answered:
                day = min(e["days"][-1] + dt.timedelta(days=self.rng.randint(0, 12)), campaign["_closes"])
                when = stamp(day, self.rng.randint(8, 21), self.rng.choice([2, 17, 33, 48]))
            self.b.add("evaluation-invitation", {
                "campaignId": campaign["uuid"], "courseId": self.courses[course["key"]]["uuid"], "cohortId": e["cohort"]["row"]["uuid"],
                "learnerId": p["nc"], "hasResponded": answered, "respondedAt": when, "campaignClosesAt": campaign["closesAt"],
                "academicYear": YEAR, "period": QUARTERS[q][0],
            })
            if answered:
                self.responses.append((row, q, when))

    def add_evaluation_responses(self) -> None:
        """The answered evaluations, scored higher once a course's improvement action has taken effect."""
        self.rng.shuffle(self.responses)
        self.responses.sort(key=lambda x: (x[1], x[0]["edition"]["course"]["key"], x[2]))
        self.scores: dict[tuple[str, int], list[tuple[int, str]]] = {}
        for row, q, when in self.responses:
            e, course = row["edition"], row["edition"]["course"]
            base = QUALITY_BASE.get(course["key"], (4.2, 4.3))[1 if (course["key"], q) in self.after_action else 0]
            overall = max(1, min(5, round(self.rng.gauss(base, 0.7))))
            answers = []
            for qid, _nl, _en, kind in EVALUATION_QUESTIONS:
                if kind == "likert-5":
                    penalty = 0.6 if qid == "q3" and course["key"] == "HEF" and (course["key"], q) not in self.after_action else 0
                    value = overall if qid == "q5" else max(1, min(5, round(overall + self.rng.gauss(0, 0.6) - penalty)))
                    answers.append({"questionId": qid, "ratingValue": value})
                elif self.rng.random() < 0.3 and course["key"] in FREE_TEXT:
                    answers.append({"questionId": qid, "textValue": self.rng.choice(FREE_TEXT[course["key"]])})
            self.b.add("course-evaluation-response", {
                "campaignId": self.campaigns[q]["uuid"], "courseId": self.courses[course["key"]]["uuid"], "cohortId": e["cohort"]["row"]["uuid"],
                "teacherId": e["trainer"], "academicYear": YEAR, "period": QUARTERS[q][0], "overallScore": float(overall), "answers": answers,
                "submittedAt": when, "lifecycle": "submitted",
            })
            self.scores.setdefault((course["key"], q), []).append((overall, when))

    def add_quality_scores(self) -> None:
        """A quality score per course per quarter, from its invitations and responses."""
        invitations: dict[tuple[str, int], int] = {}
        for row in self.invited:
            key = (row["edition"]["course"]["key"], self.quarter_of(row["edition"]["days"][-1]))
            invitations[key] = invitations.get(key, 0) + 1
        self.quality: dict[tuple[str, int], dict] = {}
        for key in sorted(invitations, key=lambda k: (k[1], [c["key"] for c in COURSES].index(k[0]))):
            got = self.scores.get(key, [])
            self.quality[key] = self.b.add("course-quality-score", {
                "courseId": self.courses[key[0]]["uuid"], "teacherId": None, "academicYear": YEAR, "period": QUARTERS[key[1]][0],
                "responseCount": len(got), "invitationCount": invitations[key],
                "averageOverallScore": round(sum(s for s, _w in got) / len(got), 2) if got else None,
                "responseRate": round(len(got) / invitations[key], 2), "lastRecomputedAt": max((w for _s, w in got), default=None),
            })

    def add_improvement_actions(self) -> None:
        """The improvement actions the quality scores led to."""
        for key, label, target, state, findings, action in IMPROVEMENTS:
            q = [lab for lab, _s, _e in QUARTERS].index(label)
            if (key, q) not in self.quality:
                raise RuntimeError(f"improvement action for {key} in {label} has no quality score to answer")
            reviewed = next_office_day(self.campaigns[q]["_closes"] + dt.timedelta(days=7))
            self.b.add("improvement-action", {
                "campaignId": self.campaigns[q]["uuid"], "courseId": self.courses[key]["uuid"], "reviewedBy": QUALITY, "reviewedAt": stamp(reviewed, 14, 0),
                "findings": findings, "actionDescription": action, "targetPeriod": target, "lifecycle": state,
            })

    def stamp_learner_group_labels(self) -> None:
        """Every learner's group line, stamped once every enrolment exists."""
        stamp_group_labels(self.b)

    def strip_private_fields(self) -> None:
        """Drops the private working fields every object carried while the set was built."""
        for rows in self.b.buckets.values():
            for obj in rows:
                for private in [k for k in obj if k.startswith("_")]:
                    del obj[private]

    # Regulation's own slug is its code (^[A-Z0-9_-]+$), and the contract takes the
    # slug from the object for such a schema. AVG is seeded by the register. The
    # institute trains people for their employers and obliges none of them itself,
    # so no audience is set: the rows name the certificate and how long it lasts.
    def regulation(self, code: str, name: str, description: str, criteria: str, renewal: int | None, annual: bool) -> None:
        fields = {"slug": code, "name": name, "description": description, "applicabilityCriteria": criteria,
                  "audienceScope": "role-specific", "audienceRoles": [], "requiresAnnualRenewal": annual}
        if renewal is not None:
            fields["renewalCycleMonths"] = renewal
        fields.update({"active": True, "ragRedThreshold": 70, "ragAmberThreshold": 90, "lifecycle": "published"})
        self.b.add("regulation", fields)

    def assemble(self) -> dict:
        """The regulations the courses and certificates answer to (D29), then the profile file's content."""
        self.regulation("VCA", "VCA, veiligheid, gezondheid en milieu",
                        "Het VCA-diploma voor operationele medewerkers, tien jaar geldig.",
                        "Wie op locatie werkt, als de werkgever of opdrachtgever het vraagt.", 120, False)
        self.regulation("ARBOWET-BHV", "Bedrijfshulpverlening (Arbowet artikel 15)",
                        "Het BHV-certificaat: eerste hulp, brand blussen en ontruimen, met een herhaling elk jaar.",
                        "Bedrijfshulpverleners die hun werkgever aanwijst.", 12, True)
        self.regulation("ARBOWET-PREVENTIE", "Preventiemedewerker (Arbowet artikel 13)",
                        "De preventiemedewerker helpt de werkgever met de risico-inventarisatie en het plan van aanpak.",
                        "Medewerkers die hun werkgever als preventiemedewerker aanwijst.", None, False)
        self.regulation("ARBOBESLUIT-HEFTRUCK", "Heftruckcertificaat (Arbobesluit artikel 7.32)",
                        "Een heftruck bedienen mag alleen met aantoonbare deskundigheid; het certificaat is vijf jaar geldig.",
                        "Heftruckchauffeurs in magazijn, bouw en installatie.", 60, False)
        self.regulation("NIS2", "NIS2, informatiebeveiliging voor medewerkers",
                        "Wat de NIS2-richtlijn van medewerkers vraagt: phishing herkennen, incidenten melden en veilig werken.",
                        "Medewerkers van organisaties die onder NIS2 vallen, zoals zorg en gemeenten.", 12, True)

        add_story(self.b, self.school, self.location)
        stamp_employer_copies(self.b)
        stamp_certificate_copies(self.b)
        files = certificate_files(self.b)

        shipped = {r["slug"] for r in self.b.buckets["regulation"]}
        for rows in self.b.buckets.values():
            for row in rows:
                code = row.get("regulationSlug")
                if code is not None and code != "AVG" and code not in shipped:
                    raise RuntimeError(f"{row['slug']} points at regulation {code}, which this set does not ship")

        objects = {name: rows for name, rows in self.b.buckets.items() if rows}
        total = sum(len(rows) for rows in objects.values())
        return {
            "openapi": "3.0.0",
            "info": {
                "title": "Learniq example set: Training institute",
                "version": "1.2.0",
                "description": (f"{INSTITUTE}, a fictional trade academy for installers in the fictional town of {TOWN}, through the 2025-2026 year, "
                                "and the autumn of 2026 for one client company, Jansen Installatietechniek BV, as the portal designs show it."),
            },
            "x-openregister": {
                "type": "profile",
                "app": "learniq",
                "profile": {
                    "id": SET,
                    "segment": SET,
                    "label": "Training institute",
                    "description": "A fictional training institute with open courses, participants from client companies and a full year.",
                    "order": 6,
                    "objectCount": total,
                    "icon": "AccountSchoolOutline",
                },
                "description": (
                    "An example set an operator picks in the first-time setup wizard (ADR-042, decision D21). NEVER imported on install. "
                    "Every object carries @self.configuration/register/schema and a fixed uuid in the ee06 namespace, so the import resolves "
                    "the live learniq register without this descriptor declaring components.registers (which would re-point the register at "
                    "this profile config id and overwrite its authorization block), a second load adds nothing, and occ "
                    "learniq:example-set:remove training removes exactly these objects. Generated by scripts/example-sets/training.py; the "
                    "contract is openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md. Every person, company, address and code in it is fictional."
                ),
                "seedData": {
                    "description": (
                        "One training institute with one location and a public catalogue of fourteen courses with prices, about 150 "
                        "participants from six client companies and private individuals, trainers who teach every edition, a morning and "
                        "an afternoon session per training day with every participant marked, knowledge tests with resits, signed attestations, "
                        "certificates with expiry and renewal, a leadership programme with intake rounds and a waiting list, quarterly course "
                        "evaluations with quality scores and improvement actions, the course package imports and export round trips, "
                        "the regulations the certificates answer to, and the autumn of 2026 for one client company: Jansen Installatietechniek BV, "
                        "its four installers, their F-gassen and heat pump courses in October and November, and the certificates they hold."
                    ),
                    "objects": objects,
                },
            },
            "paths": {},
            "components": {},
            # The PDFs the load attaches to these rows (ExampleSetFiles); the import never reads this key.
            "x-example-files": files,
        }


if __name__ == "__main__":
    sys.exit(main(Script(SET, __doc__, build)))
