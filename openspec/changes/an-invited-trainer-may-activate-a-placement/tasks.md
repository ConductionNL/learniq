# Tasks: an-invited-trainer-may-activate-a-placement

- [x] **T1**: Ruben reads the proposal and decides whether an invitation may carry a POK signature
  - Decided 25 Nov 2026 08:55 CET (FINISH-ORDER.md): yes, at `minTrust: low`, stamped `assuranceLevel: basic` server side
- [x] **T2**: `signPraktijkovereenkomst` becomes an `endpoint-forward` at `minTrust: low`, posting to learniq's own endpoint
  - PHPUnit on the provider's normalised output
- [x] **T3**: the endpoint verifies the assertion, takes the signer from its claim, and writes `signerId`, `signerRole`, `signedAt`, `method` and `assuranceLevel` server side
  - PHPUnit over the real verifier, and the real payload against the shipped `PokSignature` fragment
- [x] **T4**: `bpv_pok_min_assurance` (default `basic`) is read on every write; below it the signature is refused and the refusal names the level required
- [x] **T5**: e2e in `trainer-flows.spec.ts`: step e turns from "her signature is refused" into "her signature is stored and says `basic`", and a school floor of `substantial` refuses it again
  - written, runs in nightly (needs a live instance with portaliq)
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main dc43417a, portaliq development 704aaf8, thematiq development, learniq development bda4a55; po, mbo and training sets loaded, esdoornveen portal with organisation `default-organisation`), twice each: `trainer-flows.spec.ts` 7/7 with `AUDIENCE_FLOW_PORTAL=esdoornveen`, step e included. The suite's own placement now carries a verified `trainingCompanyVerification` (BpvConfirmationGuard, since workplace-leerbedrijf-check-through-integriq), as mbo-trainer-flows.spec.ts already did; without it setup stopped at confirm (422).
- [x] **T6**: the placement's lifecycle is unchanged; assert that an activated placement still needs every signature it needed before
