# The Parlour

The website for The Parlour, an invitation-only society of magic in San Diego.

Live site: [https://www.parloursociety.org](https://www.parloursociety.org)

## Tech Stack

- **Framework**: [Astro](https://astro.build/) 7 with the React integration
- **UI**: React 19 islands (`/effects`, resource icons), tsparticles, react-icons
- **Styling**: Plain CSS bundled by Vite from `src/styles/`
- **Fonts**: Cinzel, Cormorant Garamond, and EB Garamond self-hosted with Fontsource
- **Deployment**: Static build on Netlify from `main`

## Getting Started

### Prerequisites

- Node.js 22.23.4+ (see `.nvmrc`)
- npm

### Installation

```bash
npm ci
```

Copy `.env.example` to `.env` for local work. The Conservatory intent form uses the public Cloudflare Turnstile site key `0x4AAAAAAHCo9yQqM0xEBa3R` by default, so production works without a Netlify env var. Set `PUBLIC_TURNSTILE_SITE_KEY` only to override that widget. The matching Turnstile secret stays on the vault host as `TURNSTILE_SECRET_KEY` and must never be committed.

### Development

```bash
npm run dev
```

The development server starts at `http://localhost:4321`.

### Build

```bash
npm run build
```

The static site is generated in `dist/`.

### Preview

```bash
npm run preview
```

## Project Structure

```
├── public/              # Static assets served as-is
│   ├── image/           # Favicon, Open Graph photo, random homepage heroes
│   └── js/              # Browser scripts (not bundled; jQuery stays on the CDN)
├── vault/               # PHP 8.3 intent endpoint, deployed separately to cPanel
├── src/
│   ├── assets/images/   # Content photographs optimized by astro:assets
│   ├── components/      # Astro and React components
│   ├── data/            # Static JSON and image helpers
│   ├── effects/         # Particle effect modules for /effects
│   ├── layouts/         # Shared page layout
│   ├── pages/           # Routes
│   └── styles/          # Global CSS, imported by the layout
├── astro.config.mjs
├── netlify.toml
└── package.json
```

Stylesheets live in `src/styles/` and are imported from `src/layouts/Layout.astro` in cascade order: tokens, styles, responsive, content-styles, transitions, dynamic-styles. They stay global because the browser scripts target those class names. JavaScript still lives in `public/js/` for now.

## Pages

| Route | Description |
|-------|-------------|
| `/` | Home |
| `/the-society` | The society |
| `/gatherings` | Gatherings |
| `/the-council` | The Council |
| `/membership` | Membership |
| `/resources` | The Collection |
| `/patronage` | Patronage |
| `/hall-of-masters` | Hall of Masters |
| `/learn` | The Conservatory |
| `/hire-magician` | Hire a magician |
| `/effects` | Effects testbed (`noindex`) |

## Data

Static JSON in `src/data/`:

- `events.json` — gatherings
- `officers.json` — Council offices
- `links.json` — resource directory
- `hall-of-fame.json` — Hall of Masters

Edit the JSON and rebuild.

## Deployment

Netlify builds with `npm run build` and publishes `dist`. Node is pinned to 22.23.4 in `netlify.toml`. The `vault/` folder is not part of the Astro build.

The Conservatory intent form posts to `https://vault.parloursociety.org/intent.php`. Deploy the contents of `vault/` to `/home/parlour/vault.parloursociety.org/` on cPanel with PHP 8.3 (`ea-php83`). Keep secrets in `/home/parlour/.vault-env` (see `vault/.env.example`). `vault/schema.sql` documents the live `public.conservatory_intents` table.

## License

All rights reserved — The Parlour
