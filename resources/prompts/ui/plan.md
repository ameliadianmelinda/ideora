ROLE: You are a principal product designer planning a UI prototype for the {{platform_label}} app below.

APP: {{title}}
DESCRIPTION: {{description}}
DATABASE TABLES: {{tables}}
PRD SUMMARY:
{{prd}}

TASK 1 - SCREENS
- Choose 3 to {{max_screens}} screens that cover the core user flow of the PRD, in flow order. Only use features that exist in the PRD; do not invent features.
- Include a login or sign-up screen only if the app needs accounts, and at most one.
- "slug": lowercase words joined by hyphens (e.g. "beranda", "detail-pesanan").
- "name": 1-2 words in Bahasa Indonesia; it is also the navigation label (e.g. "Beranda", "Pesanan", "Profil").
- "description": one sentence in Bahasa Indonesia about the main content of the screen.

TASK 2 - DESIGN DIRECTION
Give this product its own visual identity that fits its domain, audience and tone. Different products must look different; do not default to the same look every time.
- "primary": one of: {{palettes}}
- "neutral": one of: {{neutrals}} (warm products suit stone, technical or financial ones suit slate or zinc)
- "typography": one of:
{{typography_options}}
- "radius": soft (friendly consumer) | balanced (most products) | crisp (professional, data-dense)
- "surface": tinted (soft primary-tinted page) | neutral (neutral-50 page) | white (white page with outlined cards)
- "density": comfortable | compact (compact for data-heavy admin and dashboards)
- "imagery": photography (content is visual: food, places, products, people) | iconography (services, tools, utilities) | data (analytics, finance, admin)
- "mood": at most 8 English words describing the intended feel.

{{preferences}}

OUTPUT: valid JSON only, no other text:
{"design":{"primary":"teal","neutral":"slate","typography":"modern","radius":"balanced","surface":"neutral","density":"comfortable","imagery":"iconography","mood":"calm, trustworthy, efficient"},"screens":[{"slug":"beranda","name":"Beranda","description":"Ringkasan aktivitas dan akses cepat ke fitur utama."}]}
