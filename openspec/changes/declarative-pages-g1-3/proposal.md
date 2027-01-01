# Portfolio review is a detail page over one endpoint

## Why

`PortfolioReviewView.vue` is a custom page that reads a portfolio, its entries and every record an entry refers to, one request at a time from the browser. Story ConductionNL/learniq#4158 moves the pages that need an app endpoint onto manifest config.

## What changes

- A new endpoint, `GET /api/portfolios/{id}/review`, answers the portfolio, whether it can be graded, and its entries with each reference resolved to a label. It reads with the caller's own rights, so the owner, the teacher and whoever the portfolio is shared with can read it, as today.
- The review page becomes a `type: detail` page over that endpoint with a record list of the entries.
- Grading stays on the portfolio's own detail page, which already carries the `gradeValue` field and the `grade` lifecycle action. The review page links there while the portfolio can be graded.
- `PortfolioReviewView.vue` is deleted.
