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

export { SITE_URL };
