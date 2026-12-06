- Desktop web at 1280px. Root: <div class="flex min-h-screen {{page_bg}}"> then <main class="flex-1 px-10 py-8"> with the content in max-w-6xl and {{section_gap}} between sections.
- Page header: title (font-display) with one supporting sentence in the muted neutral; on the right, a search field or filters and the single primary action. Notification button and avatar only where the app has accounts.
- Choose the composition that fits the screen's job instead of a generic card grid:
  DASHBOARD: a row of 3-4 KPI stat cards (icon tile, value text-2xl font-semibold, trend chip), a chart card and a list or table with avatars.
  CATALOG: filters as chips or a segmented control, then a 3-4 column grid of photo cards (image h-44 object-cover, name, meta, price, action).
  DETAIL: a wide left column (large media, key facts, tabs) and a narrower right column with a sticky summary card and the primary action.
  FORM / FLOW: a focused centered column (max-w-2xl) with grouped fields, a step indicator and a summary aside if useful.
- Tables: header text-xs font-medium in the muted neutral, rows py-3 with divide-y, first column with avatar or thumbnail, statuses as soft badges.
