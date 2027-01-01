# The enrolment forecast page is manifest config

`EnrolmentForecast` on `/reports/enrolment-forecast` becomes a declared `type: "dashboard"` page (story 4630). The shared header and the title come from the manifest. The body is one section, `EnrolmentForecastView`, registered as `kind: "section"`.

The section keeps the scenario picker, Copy scenario, the editable rates and intake matrices, the compute action and the forecast tables. The scenario is one editable record that the compute action posts and rereads, so no stat, chart or table widget replaces it. The view loses its own page header.
