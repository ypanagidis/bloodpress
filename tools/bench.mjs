// Head-to-head apples-to-apples benchmark: Stock WordPress (PHP 8.4 + MySQL 8) vs Native BloodPress (Blood + PG 18).
// usage: node tools/bench.mjs REFERENCE_URL BLOODPRESS_URL USER PASSWORD [CONCURRENCY]
import { performance } from "node:perf_hooks";

const [refUrl, bpUrl, user = "admin", pass = "reference", concStr = "8"] = process.argv.slice(2);
if (!refUrl || !bpUrl) {
  console.error("usage: node tools/bench.mjs REFERENCE_URL BLOODPRESS_URL [USER] [PASSWORD] [CONCURRENCY]");
  process.exit(2);
}
const CONCURRENCY = Number(concStr) || 8;

async function loginCookie(baseUrl) {
  const body = new URLSearchParams({
    log: user,
    pwd: pass,
    "wp-submit": "Log In",
    redirect_to: `${baseUrl}/wp-admin/`,
    testcookie: "1",
  });
  const res = await fetch(`${baseUrl}/wp-login.php`, {
    method: "POST",
    redirect: "manual",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
      Cookie: "wordpress_test_cookie=WP%20Cookie%20check",
    },
    body: body.toString(),
  });
  const setCookies = res.headers.getSetCookie ? res.headers.getSetCookie() : [];
  const pairs = setCookies.map((c) => c.split(";")[0]).filter((c) => c.includes("wordpress_"));
  if (!pairs.length) {
    throw new Error(`Login failed on ${baseUrl}: status=${res.status}, cookies=${JSON.stringify(setCookies)}`);
  }
  return pairs.join("; ");
}

function pct(sorted, p) {
  if (!sorted.length) return 0;
  const idx = Math.min(sorted.length - 1, Math.floor((p / 100) * sorted.length));
  return sorted[idx];
}

async function benchEndpoint(baseUrl, path, { cookie = "", iterations = 30, warmup = 5, bustCache = false, expectStatus = 200 } = {}) {
  const mkUrl = (i) => {
    if (!bustCache) return `${baseUrl}${path}`;
    const sep = path.includes("?") ? "&" : "?";
    return `${baseUrl}${path}${sep}_bench=${i}`;
  };
  const headers = {};
  if (cookie) headers.Cookie = cookie;
  else if (bustCache) headers.Cookie = "wordpress_logged_in_bench=bypass";

  // Warmup
  for (let i = 0; i < warmup; i++) {
    const r = await fetch(mkUrl(`w${i}`), { redirect: "manual", headers });
    await r.arrayBuffer();
    if (r.status !== expectStatus) {
      return { error: `HTTP ${r.status} (expected ${expectStatus}) loc=${r.headers.get("location") || ""}` };
    }
  }

  // Serial latency measurement
  const times = [];
  let bytes = 0;
  for (let i = 0; i < iterations; i++) {
    const t0 = performance.now();
    const r = await fetch(mkUrl(i), { redirect: "manual", headers });
    const buf = await r.arrayBuffer();
    const dt = performance.now() - t0;
    if (r.status !== expectStatus) {
      return { error: `HTTP ${r.status} at iter ${i}` };
    }
    bytes = buf.byteLength;
    times.push(dt);
  }
  times.sort((a, b) => a - b);

  // Concurrent throughput measurement (2.5s window)
  const durationMs = 2500;
  const endAt = performance.now() + durationMs;
  let count = 0;
  let errors = 0;
  let seq = 10000;
  const tStart = performance.now();
  await Promise.all(
    Array.from({ length: CONCURRENCY }, async () => {
      while (performance.now() < endAt) {
        const id = seq++;
        try {
          const r = await fetch(mkUrl(id), { redirect: "manual", headers });
          await r.arrayBuffer();
          if (r.status === expectStatus) count++;
          else errors++;
        } catch {
          errors++;
        }
      }
    })
  );
  const elapsedSec = (performance.now() - tStart) / 1000;
  return {
    p50: pct(times, 50),
    p95: pct(times, 95),
    p99: pct(times, 99),
    rps: count / elapsedSec,
    bytes,
    errors,
  };
}

const [refCookie, bpCookie] = await Promise.all([loginCookie(refUrl), loginCookie(bpUrl)]);

const cases = [
  { name: "Home `/` (cached)", path: "/", auth: false, bustCache: false },
  { name: "Home `/` (truly uncached SSR)", path: "/", auth: false, bustCache: true },
  { name: "Single `/2026/12/24/hello-world/` (uncached SSR)", path: "/2026/12/24/hello-world/", auth: false, bustCache: true },
  { name: "Category `/category/uncategorized/` (uncached)", path: "/category/uncategorized/", auth: false, bustCache: true },
  { name: "Search `/?s=Hello` (uncached)", path: "/?s=Hello", auth: false, bustCache: true },
  { name: "REST `/wp-json/wp/v2/posts`", path: "/wp-json/wp/v2/posts", auth: false, bustCache: false },
  { name: "Login `/wp-login.php`", path: "/wp-login.php", auth: false, bustCache: false },
  { name: "Admin Dashboard `/wp-admin/index.php`", path: "/wp-admin/index.php", auth: true, bustCache: false },
  { name: "Admin Posts `/wp-admin/edit.php`", path: "/wp-admin/edit.php", auth: true, bustCache: false },
  { name: "Gutenberg `/wp-admin/post-new.php`", path: "/wp-admin/post-new.php", auth: true, bustCache: false, iterations: 15, warmup: 3 },
  { name: "Site Editor `/wp-admin/site-editor.php`", path: "/wp-admin/site-editor.php", auth: true, bustCache: false, iterations: 15, warmup: 3 },
];

console.log(`Benchmarking Stock WP (${refUrl}) vs Native BloodPress (${bpUrl}), concurrency=${CONCURRENCY}\n`);
console.log("| Endpoint | Stock PHP p50 | BloodPress p50 | Latency Speedup | Stock req/s | BloodPress req/s | Throughput Speedup | Bytes (Ref / BP) |");
console.log("| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |");

let failures = 0;
for (const c of cases) {
  const opts = {
    iterations: c.iterations || 30,
    warmup: c.warmup || 5,
    bustCache: c.bustCache,
  };
  const rRef = await benchEndpoint(refUrl, c.path, { ...opts, cookie: c.auth ? refCookie : "" });
  const rBp = await benchEndpoint(bpUrl, c.path, { ...opts, cookie: c.auth ? bpCookie : "" });
  if (rRef.error || rBp.error) {
    failures++;
    console.log(`| ${c.name} | ${rRef.error || rRef.p50.toFixed(2) + " ms"} | ${rBp.error || rBp.p50.toFixed(2) + " ms"} | ERR | - | - | - | - |`);
    continue;
  }
  const latX = rRef.p50 / rBp.p50;
  const rpsX = rBp.rps / rRef.rps;
  console.log(
    `| ${c.name} | ${rRef.p50.toFixed(2)} ms | ${rBp.p50.toFixed(2)} ms | **${latX.toFixed(1)}x** | ${rRef.rps.toFixed(0)} | ${rBp.rps.toFixed(0)} | **${rpsX.toFixed(1)}x** | ${rRef.bytes} / ${rBp.bytes} |`
  );
}
process.exit(failures ? 1 : 0);
