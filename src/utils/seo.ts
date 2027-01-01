const SITE_URL = "https://www.parloursociety.org";

export function withTrailingSlashPath(pathname: string): string {
  if (!pathname || pathname === "/") {
    return "/";
  }

  const normalized = pathname.startsWith("/") ? pathname : `/${pathname}`;
  return normalized.endsWith("/") ? normalized : `${normalized}/`;
}

export function toCanonicalUrl(urlOrPath: string): string {
  const url = new URL(urlOrPath, SITE_URL);

  if (url.origin !== SITE_URL) {
    return url.href;
  }

  const pathname = withTrailingSlashPath(url.pathname);
  return `${SITE_URL}${pathname}${url.search}`;
}

const PAGE_BREADCRUMB_NAMES: Record<string, string> = {
  "/": "Home",
  "/hire-magician/": "Hire a Magician in San Diego",
  "/hire-magician/corporate-events/": "Corporate Magician San Diego",
  "/hire-magician/weddings/": "Wedding Magician San Diego",
  "/hire-magician/close-up-cocktail-hour/": "Close-Up Magician San Diego",
  "/san-diego-magic-club/": "San Diego Magic Club",
  "/the-society/": "The Society",
  "/membership/": "Membership",
  "/gatherings/": "Gatherings",
  "/learn/": "The Conservatory of Conjury",
  "/the-council/": "The Council",
  "/hall-of-masters/": "Hall of Masters",
  "/resources/": "Magic Resource Library",
  "/patronage/": "Patronage",
};

export function breadcrumbSchema(pathname: string, pageName?: string) {
  const path = withTrailingSlashPath(pathname.replace(/\/index\.html$/, "/").replace(/\.html$/, "/"));
  const name = pageName || PAGE_BREADCRUMB_NAMES[path];

  if (!name) {
    return null;
  }

  const items = [
    {
      "@type": "ListItem",
      position: 1,
      name: "Home",
      item: `${SITE_URL}/`,
    },
  ];

  if (path !== "/") {
    const hireParent = "/hire-magician/";
    if (path.startsWith(hireParent) && path !== hireParent) {
      items.push({
        "@type": "ListItem",
        position: 2,
        name: "Hire a Magician",
        item: `${SITE_URL}${hireParent}`,
      });
      items.push({
        "@type": "ListItem",
        position: 3,
        name,
        item: `${SITE_URL}${path}`,
      });
    } else {
      items.push({
        "@type": "ListItem",
        position: 2,
        name,
        item: `${SITE_URL}${path}`,
      });
    }
  }

  return {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: items,
  };
}

export { SITE_URL };
