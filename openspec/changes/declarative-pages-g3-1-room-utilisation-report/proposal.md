# The room use page is manifest config

`RoomUtilisationReport` on `/reports/room-use` becomes a declared `type: "dashboard"` page (story 4624, a slice of the declarative pages work). The shared header, the title and the intro line come from the manifest. The body is one section, `RoomUtilisationReport`, registered as `kind: "section"`.

The section keeps the period, room kind and building filters, the per-room table, the weekday by hour grid, the lessons without a room, the opening hours editor and the CSV export. They feed one request, `GET /api/reports/room-use`, and no stat, chart or table widget takes the computed weekday grid. The view loses its own header and intro.
