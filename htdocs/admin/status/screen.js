"use strict";
const $ = (id) => document.getElementById(id),
  form = $("form"),
  f = (name) => form.elements.namedItem(name);
const languages = { hi: "हिंदी", en: "English", mai: "मैथिली" },
  kinds = { text: "टेक्स्ट", photo: "फ़ोटो", video: "वीडियो" };
let data,
  busy = false,
  editing = null,
  base,
  localUrl,
  timer,
  skew = 0,
  auto = false;
const el = (tag, content = "", cls = "") => {
  const n = document.createElement(tag);
  n.textContent = content;
  n.className = cls;
  return n;
};
const text = (v, l = "hi") => v?.[l] || v?.en || v?.hi || v?.mai || "";
const flag = (v) => Number(v) === 1;
const now = () => Date.now() + skew;
const stamp = (v) => (v ? Date.parse(v.replace(" ", "T") + "Z") : null);
const ist = (v) =>
  v ? new Date(stamp(v) + 19800000).toISOString().slice(0, 16) : "";
const fmt = (v) => (v ? ist(v).replace("T", " ") : "स्थायी");
const group = (id) => data.circles.find((c) => String(c.id) === String(id));
const title = (i) =>
  text(i.labels.title) ||
  text(i.labels.header) ||
  text(i.labels.content) ||
  text(i.labels.caption) ||
  kinds[i.kind];
const opts = (n, filter = false) => {
  const rows = data.circles.map((c) => new Option(text(c.names), c.id));
  if (filter) rows.unshift(new Option("सभी सर्कल", ""));
  n.replaceChildren(...rows);
};
function say(s, stay = false) {
  const t = $("toast");
  clearTimeout(timer);
  ($("editor").open ? $("editor") : document.body).append(t);
  t.textContent = s;
  t.hidden = false;
  if (!stay) timer = setTimeout(() => (t.hidden = true), 6000);
}
async function request(action, obj = {}) {
  const body = obj instanceof FormData ? obj : new FormData();
  if (body !== obj)
    Object.entries(obj).forEach(([k, v]) => body.set(k, String(v)));
  body.set("action", action);
  const res = await fetch("index.php", {
    method: "POST",
    body,
    credentials: "same-origin",
    redirect: "error",
    headers: {
      "X-PJMC": "3",
      "X-CSRF-Token": document.querySelector("[name=csrf]").content,
    },
  });
  const r = await res.json();
  if (!res.ok) throw Error(r.error || "अनुरोध असफल।");
  return r;
}
async function task(fn) {
  if (busy) return;
  busy = true;
  document.body.classList.add("busy");
  try {
    await fn();
  } catch (e) {
    say(
      e instanceof SyntaxError || e instanceof TypeError
        ? "कनेक्शन या लॉगिन जाँचें। पेज फिर खोलें।"
        : e.message,
    );
  } finally {
    busy = false;
    document.body.classList.remove("busy");
  }
}
function button(label, click, cls = "") {
  const b = el("button", label, cls);
  b.type = "button";
  b.onclick = click;
  return b;
}
function state(row, circle) {
  const parent = circle ? null : group(row.circle_id);
  if (flag(row.draft)) return "ड्राफ्ट";
  if (flag(row.hidden) || flag(parent?.hidden)) return "छिपा";
  if ([row, parent].some((x) => x?.ends && stamp(x.ends) <= now()))
    return "समाप्त";
  if ([row, parent].some((x) => x && stamp(x.starts) > now()))
    return "निर्धारित";
  if (!flag(data.control.enabled)) return "फ़ीड बंद";
  if (+data.control.live_rev !== +data.control.revision) return "पुष्टि बाकी";
  return "प्रकाशित";
}
let observer;
function thumb(sha, name, round) {
  const wrap = el("div", name.slice(0, 1), round ? "avatar round" : "avatar");
  if (sha) {
    wrap.dataset.sha = sha;
    observer.observe(wrap);
  }
  return wrap;
}
const urls = new Map();
async function mediaUrl(sha) {
  const entry = urls.get(sha);
  if (entry && entry.until > Date.now()) return entry.promise;
  const promise = request("preview", { sha })
    .then((r) => r.url)
    .catch((e) => {
      urls.delete(sha);
      throw e;
    });
  urls.set(sha, { promise, until: Date.now() + 140000 });
  return promise;
}
const queue = [];
let active = 0;
async function pump() {
  while (queue.length && active < 3) {
    const t = queue.shift();
    if (!t.isConnected) continue;
    active++;
    mediaUrl(t.dataset.sha)
      .then((src) => {
        const img = new Image();
        img.alt = "";
        img.src = src;
        img.onload = () => t.replaceChildren(img);
      })
      .catch(() => {})
      .finally(() => {
        active--;
        pump();
      });
  }
}
observer = new IntersectionObserver((entries) => {
  for (const e of entries)
    if (e.isIntersecting) {
      observer.unobserve(e.target);
      queue.push(e.target);
    }
  pump();
});
function rowView(r, circle) {
  const name = circle ? text(r.names) : title(r),
    entity = circle ? "circle" : "item",
    pos = +r.pos;
  const members = data.items.filter(
    (i) => String(i.circle_id) === String(circle ? r.id : r.circle_id),
  );
  const max = circle ? data.circles.length : members.length;
  const box = el("article", "", "record"),
    body = el("div", "", "info"),
    actions = el("div", "", "actions");
  const s = state(r, circle),
    badge = el(
      "span",
      s,
      "badge" + (s === "प्रकाशित" ? " green" : s === "निर्धारित" ? " blue" : ""),
    );
  const main = el("div", "", "line");
  main.append(el("strong", name.slice(0, 90)), badge);
  body.append(
    main,
    el(
      "small",
      circle
        ? members.length + " स्टेटस"
        : text(group(r.circle_id)?.names) +
            " · " +
            kinds[r.kind] +
            " · " +
            r.views_total +
            " व्यू · " +
            r.likes_total +
            " लाइक",
    ),
    el("small", fmt(r.starts) + " → " + fmt(r.ends)),
  );
  const cmd = (a, extra = {}) => change(a, { entity, id: r.id, ...extra });
  const order = el("div", "", "order");
  const up = button("↑", () => cmd("position", { pos: pos - 1 })),
    down = button("↓", () => cmd("position", { pos: pos + 1 }));
  up.disabled = pos <= 1;
  down.disabled = pos >= max;
  up.title = "ऊपर";
  down.title = "नीचे";
  order.append(
    up,
    button(String(pos), () => openEditor(circle, r, false, "pos")),
    down,
  );
  actions.append(
    button("प्रीव्यू", () => openEditor(circle, r, true)),
    button("बदलें", () => openEditor(circle, r)),
    button(flag(r.hidden) ? "दिखाएँ" : "छिपाएँ", () =>
      cmd(flag(r.hidden) ? "show" : "hide"),
    ),
  );
  if (!circle)
    actions.append(
      button(flag(r.draft) ? "प्रकाशित करें" : "फिर प्रकाशित करें", () =>
        cmd("republish"),
      ),
    );
  if (+data.control.live_rev !== +data.control.revision)
    actions.append(button("फिर कोशिश", () => change("retry")));
  actions.append(
    button(
      "हटाएँ",
      () => {
        if (confirm("“" + name.slice(0, 60) + "” हटाएँ?")) cmd("delete");
      },
      "danger",
    ),
  );
  box.append(
    order,
    thumb(
      circle ? r.cover : r.thumb || r.media,
      circle ? name : kinds[r.kind],
      circle,
    ),
    body,
    actions,
  );
  return box;
}
function items() {
  const q = $("search").value.trim().toLowerCase(),
    id = $("filter").value;
  const rows = data.items.filter(
    (i) =>
      (!id || String(i.circle_id) === id) &&
      [
        ...Object.values(i.labels).flatMap((v) => Object.values(v)),
        text(group(i.circle_id)?.names),
        kinds[i.kind],
        state(i, false),
      ]
        .join(" ")
        .toLowerCase()
        .includes(q),
  );
  $("items").replaceChildren(
    ...(rows.length
      ? rows.map((i) => rowView(i, false))
      : [el("p", "कोई स्टेटस नहीं मिला।", "empty")]),
  );
}
function render(r) {
  data = r;
  skew = r.server - Date.now();
  observer.disconnect();
  const c = r.control,
    pending = +c.live_rev !== +c.revision,
    signal = +c.signalled !== +c.live_rev;
  $("summary").textContent =
    r.circles.length + " सर्कल · " + r.items.length + " स्टेटस";
  $("message").textContent = pending
    ? "बदलाव सहेजे गए हैं। फ़ीड के प्रकाशन की पुष्टि बाकी है।"
    : "फ़ीड अपडेट हो गई है। फ़ोन को अपडेट का संकेत भेजना बाकी है।";
  $("notice").hidden = !pending && !signal;
  $("global").textContent = flag(c.enabled) ? "फ़ीड बंद करें" : "फ़ीड चालू करें";
  $("global").disabled = $("addCircle").disabled = false;
  $("addItem").disabled = !r.circles.length;
  const filter = $("filter").value;
  opts($("filter"), true);
  if (group(filter)) $("filter").value = filter;
  $("circles").replaceChildren(
    ...(r.circles.length
      ? r.circles.map((c) => rowView(c, true))
      : [el("p", "शुरू करने के लिए पहला सर्कल बनाएँ।", "empty")]),
  );
  $("counts").textContent = c.mirror_at
    ? "आँकड़ों का पिछला अपडेट · " + fmt(c.mirror_at)
    : "आँकड़ों का अपडेट बाकी है।";
  items();
}
function change(action, obj = {}) {
  task(async () => {
    say("सहेज रहे हैं…", true);
    render(await request(action, { base: data.control.revision, ...obj }));
    say($("notice").hidden ? "अपडेट हो गया।" : $("message").textContent);
  });
}
$("search").oninput = items;
$("filter").onchange = items;
$("addCircle").onclick = () => openEditor(true);
$("addItem").onclick = () => openEditor(false);
$("global").onclick = () => {
  if (confirm($("global").textContent + "?"))
    change("global", { enabled: flag(data.control.enabled) ? 0 : 1 });
};
$("retry").onclick = () => change("retry");
$("mirror").onclick = () =>
  task(async () => {
    say("आँकड़े आ रहे हैं…", true);
    const r = await request("mirror");
    render(r);
    say(r.more ? "कुछ आँकड़े बाकी हैं। फिर अपडेट करें।" : "आँकड़े अपडेट हो गए।");
  });
$("cleanup").onclick = () => {
  if (confirm("कम से कम सात दिन से अनुपयोगी अधिकतम पाँच फ़ाइलें स्थायी रूप से हटाएँ?"))
    task(async () => {
      const r = await request("cleanup");
      say(r.removed + " फ़ाइलें हटीं · " + r.failed + " बाकी");
    });
};
function openEditor(circle, r = null, preview = false, focus = "") {
  if (busy || !data) return;
  form.reset();
  editing = r;
  base = data.control.revision;
  $("editor").classList.toggle("only", preview);
  $("editTitle").textContent =
    (circle ? "सर्कल" : "स्टेटस") + (preview ? " प्रीव्यू" : r ? " बदलें" : " बनाएँ");
  f("entity").value = circle ? "circle" : "item";
  f("id").value = r?.id || 0;
  opts(f("circle_id"));
  f("circle_id").value =
    r?.circle_id || $("filter").value || data.circles[0]?.id || "";
  f("pos").value = r?.pos || 1;
  f("kind").value = r?.kind || "text";
  f("seconds").value = r && r.kind !== "video" ? r.duration_ms / 1000 : 8;
  for (const n of ["show_date", "show_time"]) f(n).checked = flag(r?.[n]);
  for (const n of ["start_mode", "end_mode"]) {
    f(n).options[0].disabled = !r;
    f(n).value = r ? "keep" : n === "start_mode" ? "now" : "permanent";
  }
  f("starts").value = ist(r?.starts);
  f("ends").value = ist(r?.ends);
  $("existingTime").textContent = r
    ? "अभी " + fmt(r.starts) + " → " + fmt(r.ends)
    : "";
  $("itemOptions").hidden = $("timeFlags").hidden = $("draft").hidden = circle;
  $("translations").replaceChildren();
  const fields = circle
    ? { name: ["नाम", 70] }
    : {
        title: ["शीर्षक", 120],
        header: ["हेडर", 150],
        content: ["टेक्स्ट", 2000],
        caption: ["कैप्शन", 500],
      };
  for (const [l, label] of Object.entries(languages)) {
    const block = el("details");
    block.open = l === "hi";
    block.append(el("summary", label));
    for (const [k, [label, max]] of Object.entries(fields)) {
      const lab = el("label", label),
        input = el(["content", "caption"].includes(k) ? "textarea" : "input");
      input.name = k + "_" + l;
      input.maxLength = max;
      input.value = (circle ? r?.names : r?.labels?.[k])?.[l] || "";
      lab.append(input);
      block.append(lab);
    }
    $("translations").append(block);
  }
  $("context").textContent =
    circle && r
      ? data.items
          .filter((i) => +i.circle_id === +r.id)
          .map((i) => i.pos + ". " + title(i).slice(0, 60))
          .join(" · ")
      : flag(r?.hidden)
        ? "यह रिकॉर्ड अभी छिपा है।"
        : "";
  $("editor").showModal();
  $("editor").scrollTop = 0;
  controls();
  art();
  if (focus) f(focus).focus();
}
function controls() {
  const circle = f("entity").value === "circle",
    kind = f("kind").value,
    video = !circle && kind === "video";
  $("fileLabel").hidden = !circle && kind === "text";
  $("fileText").textContent =
    (circle ? "कवर" : video ? "MP4 वीडियो" : "फ़ोटो") +
    (editing ? " बदलें (वैकल्पिक)" : "");
  $("limit").textContent = $("fileLabel").hidden
    ? ""
    : video
      ? "H.264 · 60 सेकंड · " +
        (data.limit / 1048576).toFixed(1) +
        " MiB तक। 300 बार डाउनलोड से हर 1 MiB पर लगभग 315 MB डेटा लगेगा।"
      : "JPEG, PNG या WebP · 5 MiB और 8 MP तक";
  f("file").accept = video ? "video/mp4" : "image/jpeg,image/png,image/webp";
  $("duration").hidden = f("seconds").disabled = circle || video;
  $("startLabel").hidden = !(f("starts").required =
    f("start_mode").value === "custom");
  $("endLabel").hidden = !(f("ends").required =
    f("end_mode").value === "custom");
  $("save").textContent = circle
    ? "सहेजें"
    : f("start_mode").value === "custom"
      ? "समय के अनुसार प्रकाशित करें"
      : editing
        ? "सहेजें और प्रकाशित करें"
        : "अभी प्रकाशित करें";
  updateText();
}
function updateText() {
  const l = $("lang").value;
  const val = (k) =>
    [l, "en", "hi", "mai"]
      .map((x) => f(k + "_" + x)?.value.trim())
      .find(Boolean) || "";
  $("pHeader").textContent = val("header");
  $("pTitle").textContent = val("name") || val("title");
  $("pBody").textContent = val("content");
  $("pCaption").textContent = val("caption");
  const start =
    f("start_mode").value === "custom"
      ? f("starts").value
      : f("start_mode").value === "keep"
        ? ist(editing?.starts)
        : new Date(now() + 19800000).toISOString().slice(0, 16);
  $("pDate").textContent =
    (f("show_date").checked ? start.slice(0, 10) : "") +
    " " +
    (f("show_time").checked ? start.slice(11) : "");
}
function clearArt() {
  $("art").querySelector("video")?.pause();
  $("art").replaceChildren();
  if (localUrl) URL.revokeObjectURL(localUrl);
  localUrl = null;
}
async function art() {
  clearArt();
  const circle = f("entity").value === "circle",
    kind = f("kind").value;
  if (!circle && kind === "text") return;
  const video = !circle && kind === "video",
    file = f("file").files[0];
  const sha = circle
    ? editing?.cover
    : editing?.kind === kind
      ? editing.media
      : null;
  if (!file && !sha) return;
  const node = el(video ? "video" : "img");
  if (video) {
    node.controls = true;
    node.preload = "metadata";
    node.playsInline = true;
  }
  if (circle) node.className = "round";
  $("art").append(node);
  try {
    node.src = file
      ? (localUrl = URL.createObjectURL(file))
      : await mediaUrl(sha);
  } catch {
    if (node.isConnected) $("art").textContent = "प्रीव्यू उपलब्ध नहीं है।";
  }
}
$("lang").onchange = updateText;
form.oninput = updateText;
form.onchange = (e) => {
  if (e.target === f("kind")) f("file").value = "";
  controls();
  if ([f("file"), f("kind")].includes(e.target)) art();
};
$("close").onclick = () => {
  if (!busy) $("editor").close();
};
$("editor").oncancel = (e) => {
  if (busy) e.preventDefault();
};
$("editor").onclose = () => {
  clearArt();
  form.reset();
  editing = null;
};
async function videoUpload(file, body) {
  if (file.size > data.limit || !file.size) throw Error("वीडियो का आकार जाँचें।");
  const v = $("art").querySelector("video");
  if (
    !v ||
    !Number.isFinite(v.duration) ||
    v.duration > 60 ||
    !v.videoWidth ||
    v.readyState < 2
  )
    throw Error("वीडियो का पहला फ़्रेम लोड होने दें। अवधि 60 सेकंड तक रखें।");
  v.pause();
  const canvas = el("canvas"),
    scale = Math.min(1, 640 / Math.max(v.videoWidth, v.videoHeight));
  canvas.width = Math.max(1, Math.round(v.videoWidth * scale));
  canvas.height = Math.max(1, Math.round(v.videoHeight * scale));
  canvas.getContext("2d").drawImage(v, 0, 0, canvas.width, canvas.height);
  const thumb = await new Promise((resolve) =>
    canvas.toBlob(resolve, "image/jpeg", 0.8),
  );
  if (!thumb) throw Error("थंबनेल नहीं बना।");
  const hash = await crypto.subtle.digest("SHA-256", await file.arrayBuffer());
  const sha = Array.from(new Uint8Array(hash), (x) =>
    x.toString(16).padStart(2, "0"),
  ).join("");
  const { upload } = await request("prepare", { sha, bytes: file.size });
  if (upload) {
    const result = await fetch(upload, {
      method: "PUT",
      redirect: "error",
      credentials: "omit",
      body: file,
      headers: { "Content-Type": "video/mp4", "x-upsert": "false" },
    });
    if (!result.ok && ![400, 409].includes(result.status))
      throw Error("अपलोड रुका। नेटवर्क और स्टोरेज जाँचें।");
  }
  body.set("video_sha", sha);
  body.set("thumbnail", thumb, "preview.jpg");
}
form.onsubmit = (e) => {
  e.preventDefault();
  if ($("editor").classList.contains("only")) return;
  const body = new FormData(form),
    file = f("file").files[0],
    circle = f("entity").value === "circle";
  const mode = e.submitter?.value || "publish";
  if (
    !circle &&
    editing &&
    !flag(editing.draft) &&
    mode === "draft" &&
    !confirm("ड्राफ्ट करने पर यह फ़ीड से हटेगा। जारी रखें?")
  )
    return;
  body.delete("file");
  body.set("save_as", mode);
  body.set("base", base);
  task(async () => {
    say("सहेज रहे हैं…", true);
    if (file) {
      if (!circle && f("kind").value === "video") {
        say("वीडियो जाँच और अपलोड…", true);
        await videoUpload(file, body);
      } else body.set(circle ? "cover" : "file", file);
    }
    const r = await request("save", body);
    $("editor").close();
    render(r);
    say(
      !$("notice").hidden
        ? $("message").textContent
        : mode === "draft"
          ? "ड्राफ्ट सहेजा गया।"
          : "बदलाव सहेज लिया गया।",
    );
  });
};
task(async () => {
  render(await request("read"));
  if (!$("notice").hidden) render(await request("resume"));
  if (
    data.items.length &&
    (!data.control.mirror_at || now() - stamp(data.control.mirror_at) > 60000)
  ) {
    try {
      const r = await request("mirror");
      render(r);
      if (r.more) say("कुछ आँकड़े बाकी हैं। फिर अपडेट करें।");
    } catch {
      say("पुराने आँकड़े दिख रहे हैं। बाद में अपडेट करें।");
    }
  }
});
