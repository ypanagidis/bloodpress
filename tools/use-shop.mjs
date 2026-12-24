// Uses WooCommerce as a shop owner and a customer do, and prints every answer without what differs by
// nature. Run it on two fresh sites with WooCommerce active, then compare what it printed.
// usage: node tools/use-shop.mjs SITE_URL USER PASSWORD > answers.txt
const [site, user, password] = process.argv.slice(2); const jar = new Map([["wordpress_test_cookie", "WP%20Cookie%20check"]]);
const get = async (path, o = {}, j = jar) => { const r = await fetch(path.startsWith("http") ? path : site + path, { redirect: "manual", ...o, headers: { cookie: [...j].map(([k, v]) => `${k}=${v}`).join("; "), ...o.headers } }); for (const l of r.headers.getSetCookie()) { const p = l.split(";")[0]; j.set(p.slice(0, p.indexOf("=")), p.slice(p.indexOf("=") + 1)); } return { status: r.status, h: r.headers, to: r.headers.get("location")?.replace(site, "SITE"), text: (await r.text()).replaceAll(site, "SITE").replaceAll(site.replaceAll("/", "\\/"), "SITE") }; };
const clean = (t) => t.replace(/"(date|permalink|order_key|cart_hash|key|hash|token|nonce|payment_url|_links|generated)[\w-]*":("[^"]*"|\{.*?\}\]\})/g, "$1").replace(/\d{4}-\d\d-\d\dT[\d:]+/g, "DATE").replace(/wc_order_\w+/g, "KEY").replace(/\s+/g, " ");
const show = (name, r, n = 420) => console.log(name, r.status, r.to ?? "", clean(r.text).slice(0, n));
await get("/wp-login.php", { method: "POST", body: new URLSearchParams({ log: user, pwd: password, testcookie: "1" }) });
const nonce = (await get("/wp-admin/admin-ajax.php?action=rest-nonce")).text;
const rest = (method, route, body) => get(`/wp-json/${route}`, { method, headers: { "X-WP-Nonce": nonce, "Content-Type": "application/json" }, body: body && JSON.stringify(body) });
const id = (r) => { try { return JSON.parse(r.text).id; } catch { return 0; } };
let r = await rest("POST", "wc/v3/products/categories", { name: "Shirts", description: "All & sundry" }); show("category", r, 200); const cat = id(r);
r = await rest("POST", "wc/v3/products", { name: "Blue shirt", type: "simple", regular_price: "19.99", sale_price: "15.50", sku: "BLUE-1", manage_stock: true, stock_quantity: 7, categories: [{ id: cat }], description: "<p>Soft.</p>", weight: "0.3" }); show("product", r, 900); const p = id(r);
r = await rest("POST", "wc/v3/products", { name: "Hoodie", type: "variable", attributes: [{ name: "Size", variation: true, visible: true, options: ["S", "M"] }] }); show("variable", r, 200); const v = id(r);
for (const [o, price] of [["S", "30"], ["M", "35"]]) show("variation", await rest("POST", `wc/v3/products/${v}/variations`, { regular_price: price, attributes: [{ name: "Size", option: o }] }), 200);
show("coupon", await rest("POST", "wc/v3/coupons", { code: "ten", discount_type: "percent", amount: "10" }), 260);
show("tax", await rest("POST", "wc/v3/taxes", { country: "US", state: "CA", rate: "7.25", name: "CA Tax", shipping: false }), 260);
show("settings", await rest("PUT", "wc/v3/settings/general/woocommerce_calc_taxes", { value: "yes" }), 200);
show("cod", await rest("PUT", "wc/v3/payment_gateways/cod", { enabled: true }), 200);
show("live", await rest("PUT", "wc/v3/settings/general/woocommerce_coming_soon", { value: "no" }), 160);
r = await rest("POST", "wc/v3/orders", { payment_method: "cod", billing: { first_name: "Ada", last_name: "L", address_1: "1 Main", city: "LA", state: "CA", postcode: "90001", country: "US", email: "ada@example.com" }, line_items: [{ product_id: p, quantity: 2 }], coupon_lines: [{ code: "ten" }], set_paid: true }); show("order", r, 1500); const o = id(r);
show("note", await rest("POST", `wc/v3/orders/${o}/notes`, { note: "Packed" }), 200);
show("refund", await rest("POST", `wc/v3/orders/${o}/refunds`, { amount: "5.00", api_refund: false }), 260);
show("stock", await rest("GET", `wc/v3/products/${p}?_fields=id,name,stock_quantity,total_sales,price_html`), 400);
show("found", await rest("GET", "wc/v3/products?search=shirt&_fields=id,name"), 200);
show("report", await rest("GET", "wc/v3/reports/sales"), 400);
// A customer without an account, through the Store API
const bag = new Map(); let sn = "", ct = "";
const store = async (method, route, body) => { const r = await get(`/wp-json/wc/store/v1/${route}`, { method, headers: { "Content-Type": "application/json", Nonce: sn, ...(ct ? { "Cart-Token": ct } : {}) }, body: body && JSON.stringify(body) }, bag); sn = r.h.get("nonce") ?? sn; ct = r.h.get("cart-token") ?? ct; return r; };
show("cart", await store("GET", "cart"), 200); show("add", await store("POST", "cart/add-item", { id: p, quantity: 3 }), 700); show("apply", await store("POST", "cart/apply-coupon", { code: "ten" }), 200);
const who = { first_name: "Bo", last_name: "Z", address_1: "2 Side", city: "LA", state: "CA", postcode: "90001", country: "US", email: "bo@example.com", phone: "5551234" };
show("checkout", await store("POST", "checkout", { billing_address: who, shipping_address: who, payment_method: "cod" }), 900);
for (const path of ["/shop/", "/product/blue-shirt/", "/product/hoodie/", "/product-category/shirts/", "/cart/", "/checkout/", "/my-account/", "/wp-admin/admin.php?page=wc-orders", `/wp-admin/admin.php?page=wc-orders&action=edit&id=${o}`, "/wp-admin/edit.php?post_type=product", `/wp-admin/post.php?post=${p}&action=edit`, "/wp-admin/admin.php?page=wc-settings", "/wp-admin/admin.php?page=wc-status", "/wp-admin/admin.php?page=wc-admin"]) { const x = await get(path); const e = x.text.match(/(Fatal error|critical error)[^<]{0,300}/); console.log(path.replace(/id=\d+|post=\d+/, "N"), x.status, x.to ?? "", (x.text.match(/<title>(.*?)<\/title>/)?.[1] ?? "").slice(0, 80), Math.round(x.text.length / 1000) + "K", e?.[0] ?? ""); }
