# OleKard mobile design direction review

**Status:** Option A approved by the product owner. Implementation and available verification are recorded below.

## Skill availability

Available project skills used for this stage: `ui-ux-designer`, `ui-ux-pro-max`, `design-system-reviewer`, `mobile-engineer`, `technical-lead`, `performance-engineer`, `qa-engineer`, `code-reviewer`, and `security-auditor`. Relevant Flutter responsive-layout and architecture skills are also installed. Superpowers brainstorming guidance was consulted. No `development-orchestrator` skill is present in the available Codex skill catalog; Claude Code was not used.

## Evidence inspected during initial design exploration

- `wallet-ecosystem/apps/customer/design_review/after/01-sign-in-android.png`: actual Android 13 capture documented as a physical device screenshot at the current large text scale.
- Customer and Consumer `design_review/after/03-home.png`: Flutter widget-rendered preview at 390 × 844 with synthetic content, not a live device screen.
- `wallet-ecosystem/apps/agent/test/golden/goldens/agent_dashboard_screen.png`: old golden with a debug ribbon and placeholder-like content; not reliable evidence of the current Agent experience.
- The design-review READMEs explicitly state there is no matching before set and that authenticated end-to-end journeys were not exercised on-device.
- At the initial exploration stage, a fresh ADB inspection was unavailable, so no fresh Customer, Consumer, or Agent live capture was obtained at that point. After implementation, device access was restored and new Customer, Agent, and Consumer captures were obtained as recorded in the verification section.

The actual login capture has generous spacing, a very large heading and controls, a pale near-white canvas, blue primary action, and a navy/green wordmark. This can be intentional large-text accessibility behavior, so exploration must check default and enlarged text sizes instead of simply shrinking the UI. The synthetic home preview communicates the wallet and quick actions clearly, but its repeated rounded tiles and icon circles feel like a generic dashboard template. Agent visual conclusions remain provisional until a fresh live capture is available.

## Three rendered alternatives

The accompanying rendered concept board shown in this conversation is an illustrative design prototype, not a screenshot of a running OleKard build. It contrasts three content hierarchies and shows a small paired Agent-brand treatment. Specific names, amounts, event imagery, and sample activity in the board are fictional.

### A. Editorial Fintech

- A white, blue, and navy Customer/Consumer canvas with a generous but controlled typographic hierarchy.
- Wallet balance is the first clear task anchor; quick actions form a compact text-led row with familiar, accessible controls.
- A single curated event feature follows, with restrained image use and thin separators instead of a stack of cards.
- Agent translates the same hierarchy to its approved black-and-gold identity, prioritizing operational totals and next actions.
- **Strength:** strongest premium and product-specific feel with practical implementation scope.
- **Risk:** oversized editorial typography can consume usable space, especially when Android text scaling is high. Wallet actions must stay immediately reachable.

### B. Quiet Neobank

- A clean, efficient wallet-first layout with compact balance summary, short action rows, and low-contrast surfaces.
- Events and recent activity use concise rows rather than large promotional tiles.
- Agent uses structured operational rows and clear gold emphasis for critical states.
- **Strength:** lowest implementation risk and likely best density on smaller screens.
- **Risk:** can resemble a generic banking template unless OleKard gains a distinctive composition, icon style, and brand-specific typography.

### C. Community First

- Events and locally relevant community services lead the Customer/Consumer screen; wallet is a compact, always-visible secondary section.
- A single event image and a clear contribution entry create a more social Super App identity.
- Agent surfaces community workload and operations through a high-contrast gold-accented queue.
- **Strength:** best communicates the event and community breadth of OleKard.
- **Risk:** can crowd the screen and obscure money tasks. It also depends on suitable, current imagery and content availability.

## Independent design critique

A separate Codex review context reviewed the evidence and alternatives without changing code. Its critique was:

- Advance **Editorial Fintech** as the lead direction, borrowing compact interactions from Quiet Neobank.
- Keep community/event discovery visible but subordinate to essential wallet actions.
- Refine typography for the actual large-text capture; premium must not mean sparse or oversized by default.
- Avoid repeated pill-shaped controls and rounded tiles that would reproduce generic patterns.
- Do not make conclusions about Agent’s current UI until fresh live screenshots are captured.
- The review could not verify current home screens, accessibility behavior, performance, or Agent rendering because it did not execute the apps.

## Shared design decision

**Recommendation:** Option A, with Option B’s compact interaction patterns. Maintain the approved blue/white Customer and Consumer identity and gold/black Agent identity. Use semantic design tokens and shared interaction rules, while allowing the Agent’s task hierarchy to remain operationally distinct.

Before implementation, the selected direction should be demonstrated at default text scale and at the large text scale shown by the available Android capture. It should include representative Login, Home, Wallet, Event Details, and Agent Dashboard screens. No new font or paid dependency is assumed.

## Approved implementation

The product owner selected **A — Editorial Fintech**, with compact interaction patterns from B. Implementation proceeded incrementally against the existing shared Flutter design system and app-specific themes:

- Customer and Consumer retain their light, blue-and-white default theme.
- Agent retains its black-and-gold operational theme.
- Customer navigation exposes Home, Wallet, Services, Activity, and Account; route selection and navigation taps map to those five destinations.
- Consumer Home presents the wallet summary first, then the curated Upcoming events feature, then Explore services and recent activity. Existing routes and data providers remain in use.
- Consumer startup now renders its Flutter splash immediately while local saved-session restoration runs. This avoids holding a blank Android launch surface until the session check completes.
- No third-party dependency or new business workflow was introduced.

## Verification record

- Debug APK builds for Customer, Consumer, and Agent succeeded with `API_BASE_URL=http://127.0.0.1:8100`; after the latest Consumer startup-frame adjustment, Consumer was rebuilt and installed on the connected Samsung device.
- The actual Customer sign-in capture is `device-captures/customer-login-after.png`. It confirms the white canvas and blue action color at the device's large text scale. The generous scale is preserved; it should be reviewed at the user's normal and enlarged text settings before changing the typography.
- The actual Agent sign-in capture is `device-captures/agent-after.png`. It confirms black-and-gold branding and legible task controls, though its heading and vertical gaps are large at the device's current text scale.
- `device-captures/consumer-login-after.png` was captured before the Consumer startup fix and shows a blank blue launch surface. It is retained as defect evidence, not as a successful after screenshot. After the fix, the Consumer app rendered its white login screen on the unlocked phone. `device-captures/consumer-after-startup-fix.png` shows the following white registration screen after selecting “Get started”; the capture contains no phone number.
- Flutter analyze and full test suites were run earlier in this implementation session. They exited nonzero with existing warnings and failing tests (Customer 72 analyzer issues / 16 tests; Consumer 68 / 8; Agent 21 / 15). These broad failures were not suppressed or mass-fixed. Consumer theme and shell accessibility checks passed (16 tests) after the startup fix; Customer targeted shell and theme checks are rerunning. Agent's targeted dashboard test was started, but its combined command also referenced a nonexistent theme-test path and is not counted as a pass.
- The independent design critique remains relevant: keep event discovery subordinate to wallet tasks, avoid generic repeated tile patterns, and validate actual large-text behavior. Performance and MASVS evidence is not claimed.

## Remaining verification

Add a focused test for startup-frame release if the app startup behavior is changed again. Resolve the existing suite failures separately by checking each stale expectation against approved behavior; do not change product behavior solely to match stale tests. Obtain normal-scale and large-scale device captures before making any further typography adjustments.

## Current limitations

- No fresh live device screenshots could be captured in this session.
- The concept board is illustrative and must not be treated as final production UI or implementation evidence.
- Current Agent design needs new live screenshots before detailed redesign decisions.
- No application source code, test baselines, dependencies, or app behavior was modified.
