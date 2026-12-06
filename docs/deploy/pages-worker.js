// The _worker.js running on the Cloudflare Pages project "fcare-hospital" (https://fcare-hospital.pages.dev).
// It serves the github.io preview as it is, so the pages.dev address always shows the latest published preview.
// Deployed through the Cloudflare API (Pages direct upload with only this file). See docs/deploy/cloudflare.md.
const ORIGIN = "https://sourceconnect213-pixel.github.io";
const BASE = "/family-care";
export default {
  async fetch(request) {
    if (!["GET", "HEAD"].includes(request.method)) return new Response("This read-only preview accepts GET only.", { status: 405, headers: { Allow: "GET, HEAD" } });
    const url = new URL(request.url);
    const upstream = await fetch(ORIGIN + BASE + url.pathname + url.search, { method: request.method, headers: { "Accept": request.headers.get("Accept") || "*/*" }, redirect: "manual" });
    const headers = new Headers(upstream.headers);
    const loc = headers.get("Location");
    if (loc) headers.set("Location", loc.replace(ORIGIN + BASE, "").replace(new RegExp("^" + BASE), "") || "/");
    headers.set("X-Robots-Tag", "noindex, nofollow");
    headers.delete("Set-Cookie");
    return new Response(upstream.body, { status: upstream.status, headers });
  }
};
