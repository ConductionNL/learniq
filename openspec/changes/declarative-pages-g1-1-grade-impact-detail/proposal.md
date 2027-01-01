# The grade impact page is manifest config

`GradeImpactDetail` on `/grades/entries/:id/impact` becomes a declared `type: "dashboard"` page (story 4640). The shared header and the title come from the manifest. The body is one section, `GradeImpactDetail`, registered as `kind: "section"`, which reads the route `:id`.

The section keeps the grade, its lifecycle pill, the period average, the final-grade impact and the what-if forecast. This first step does not split the entry fields into detail widgets: the what-if forecast is computed in the browser and never saved, and the figures derive from the plan, so they stay in the section. Lifting the plain entry fields into a declared detail page is the next step. The view loses its own page header.
