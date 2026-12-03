const $ = (id) => document.getElementById(id);
const LEARNER_ID = "learner_demo_01";
async function api(path, data = null) {
  const opt = data === null ? {} : { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(data) };
  let res;
  try {
    res = await fetch((window.APP_BASE_PATH || "") + "/api/" + path, opt);
  } catch (e) {
    throw new Error("Không kết nối được máy chủ PHP. Hãy kiểm tra terminal và địa chỉ website.");
  }
  let json;
  try {
    json = await res.json();
  } catch (e) {
    throw new Error("Máy chủ không trả JSON hợp lệ (HTTP " + res.status + "). Kiểm tra lỗi PHP trong terminal.");
  }
  if (!res.ok) throw new Error(json.error || "HTTP " + res.status);
  return json;
}

// Lưu danh sách phiên + lịch sử chat trên trình duyệt
const Store = {
  KEY: "harness_sessions",
  list() {
    try {
      return JSON.parse(localStorage.getItem(this.KEY)) || [];
    } catch (e) {
      return [];
    }
  },
  save(list) {
    localStorage.setItem(this.KEY, JSON.stringify(list));
  },
  add(s) {
    const l = this.list();
    l.unshift(s);
    this.save(l);
  },
  get(id) {
    return this.list().find((x) => x.id === id) || null;
  },
  newId() {
    return "s" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
  },
  update(id, patch) {
    const l = this.list();
    const i = l.findIndex((x) => x.id === id);
    if (i < 0) return null;
    l[i] = { ...l[i], ...patch };
    this.save(l);
    return l[i];
  },
  remove(id) {
    this.save(this.list().filter((x) => x.id !== id));
    localStorage.removeItem("harness_chat_" + id);
    localStorage.removeItem("harness_work_" + id);
  },
  chat(id) {
    try {
      return JSON.parse(localStorage.getItem("harness_chat_" + id)) || [];
    } catch (e) {
      return [];
    }
  },
  saveChat(id, arr) {
    localStorage.setItem("harness_chat_" + id, JSON.stringify(arr));
  },
  work(id) {
    try {
      return JSON.parse(localStorage.getItem("harness_work_" + id)) || {};
    } catch (e) {
      return {};
    }
  },
  saveWork(id, o) {
    localStorage.setItem("harness_work_" + id, JSON.stringify(o));
  },
};

function fmtTime(ts) {
  const d = new Date(ts),
    p = (n) => String(n).padStart(2, "0");
  return p(d.getHours()) + ":" + p(d.getMinutes()) + ":" + p(d.getSeconds()) + " " + d.getDate() + "/" + (d.getMonth() + 1) + "/" + d.getFullYear();
}

// ===== Hiển thị Markdown an toàn trong khung chat (không dùng thư viện ngoài) =====
// Hỗ trợ: **đậm**, *nghiêng*, `mã`, khối ```mã```, tiêu đề #, danh sách số/gạch đầu dòng (có cấp con), $n$ -> n nghiêng.
function renderMarkdown(src) {
  const esc = (s) => s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  const fmt = (h) => h
    .replace(/\$(?! )([^$\n]{1,30}?)(?<! )\$/g, "<em>$1</em>")
    .replace(/\*\*([^*\n]+?)\*\*/g, "<strong>$1</strong>")
    .replace(/__([^_\n]+?)__/g, "<strong>$1</strong>")
    .replace(/(^|[^*\w])\*([^*\s][^*\n]*?)\*(?!\w)/g, "$1<em>$2</em>");
  const inline = (t) => t.split(/(`[^`\n]+`)/).map((p, i) => (i % 2 ? "<code>" + esc(p.slice(1, -1)) + "</code>" : fmt(esc(p)))).join("");
  const indentOf = (l) => l.match(/^\s*/)[0].replace(/\t/g, "  ").length;
  const isOrd = (l) => /^\s*\d+[.)]\s+/.test(l);
  const isBul = (l) => /^\s*[-*•]\s+/.test(l);
  const strip = (l) => l.replace(/^\s*(?:\d+[.)]|[-*•])\s+/, "");

  const lines = String(src).replace(/\r/g, "").split("\n");
  const out = [];
  let i = 0;
  while (i < lines.length) {
    const l = lines[i];
    if (/^\s*```/.test(l)) {
      const lang = l.replace(/^\s*```\s*/, "").trim().toLowerCase();
      const buf = [];
      i++;
      while (i < lines.length && !/^\s*```/.test(lines[i])) buf.push(lines[i++]);
      i++;
      // Khối mã: có số dòng; tô màu cú pháp khi là Python (hoặc không ghi ngôn ngữ).
      const hl = !lang || lang === "python" || lang === "py" || lang === "python3" ? highlightPython(buf.join("\n")) : buf.map(esc);
      out.push('<pre class="codeblock"><code style="--lnw:' + String(hl.length).length + '">' + hl.map((h) => '<span class="cl">' + h + "</span>").join("\n") + "</code></pre>");
      continue;
    }
    if (/^\s*$/.test(l)) { i++; continue; }
    let m = l.match(/^\s*#{1,6}\s+(.*)$/);
    if (m) { out.push("<p><strong>" + inline(m[1]) + "</strong></p>"); i++; continue; }

    if (isOrd(l) || isBul(l)) {
      const ordered = isOrd(l);
      const base = indentOf(l);
      const start = ordered ? parseInt(l.match(/\d+/)[0], 10) : 1;
      const items = [];
      while (i < lines.length) {
        let cur = lines[i];
        if (/^\s*$/.test(cur)) {               // dòng trống: chỉ nối tiếp nếu dòng kế vẫn thuộc danh sách
          let j = i;
          while (j < lines.length && /^\s*$/.test(lines[j])) j++;
          if (j < lines.length && (isOrd(lines[j]) || isBul(lines[j]) || indentOf(lines[j]) > base) && !/^\s*```/.test(lines[j])) { i = j; continue; }
          break;
        }
        const ind = indentOf(cur);
        if (ind > base + 1 && (isBul(cur) || isOrd(cur)) && items.length) { items[items.length - 1].subs.push(strip(cur)); i++; continue; }
        if (ind > base && items.length && !isBul(cur) && !isOrd(cur)) { items[items.length - 1].text += "\n" + cur.trim(); i++; continue; }
        if (ind <= base + 1 && (ordered ? isOrd(cur) : isBul(cur))) { items.push({ text: strip(cur), subs: [] }); i++; continue; }
        break;
      }
      const tag = ordered ? "ol" : "ul";
      out.push("<" + tag + (ordered && start !== 1 ? ' start="' + start + '"' : "") + ">" + items.map((it) =>
        "<li>" + inline(it.text).replace(/\n/g, "<br>") +
        (it.subs.length ? "<ul>" + it.subs.map((s) => "<li>" + inline(s) + "</li>").join("") + "</ul>" : "") + "</li>").join("") + "</" + tag + ">");
      continue;
    }

    const buf = [];
    while (i < lines.length && !/^\s*$/.test(lines[i]) && !/^\s*```/.test(lines[i]) && !/^\s*#{1,6}\s+/.test(lines[i]) && !isOrd(lines[i]) && !isBul(lines[i])) buf.push(lines[i++]);
    out.push("<p>" + buf.map(inline).join("<br>") + "</p>");
  }
  return out.join("");
}

// ===== Tô màu cú pháp Python (không dùng thư viện ngoài) =====
// highlightPython(code) trả về MẢNG các dòng HTML đã escape; token nhiều dòng (chuỗi """...""") được tách theo từng dòng.
const PY_KEYWORDS = new Set("False None True and as assert async await break class continue def del elif else except finally for from global if import in is lambda nonlocal not or pass raise return try while with yield".split(" "));
const PY_BUILTINS = new Set("print input int float str list dict set tuple bool len range sum min max abs sorted reversed map filter enumerate zip open round any all type isinstance chr ord format pow divmod bin hex oct repr id iter next object super".split(" "));
function escapeHtml(s) {
  return s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}
function highlightPython(code) {
  const re = /(#[^\n]*)|((?<!\w)[rRbBfFuU]{0,2}(?:"""[\s\S]*?(?:"""|$)|'''[\s\S]*?(?:'''|$)|"(?:\\.|[^"\\\n])*(?:"|(?=\n)|$)|'(?:\\.|[^'\\\n])*(?:'|(?=\n)|$)))|(\b\d[\d_]*(?:\.\d+)?(?:[eE][+-]?\d+)?\b)|(@[A-Za-z_][\w.]*)|([A-Za-z_]\w*)/g;
  const lines = [""];
  const push = (text, cls) => {
    text.split("\n").forEach((piece, i) => {
      if (i > 0) lines.push("");
      if (piece === "") return;
      const h = escapeHtml(piece);
      lines[lines.length - 1] += cls ? '<span class="' + cls + '">' + h + "</span>" : h;
    });
  };
  let last = 0, prev = "", m;
  while ((m = re.exec(code)) !== null) {
    if (m.index > last) push(code.slice(last, m.index), "");
    const t = m[0];
    let cls = "";
    if (m[1]) cls = "tk-com";
    else if (m[2]) cls = "tk-str";
    else if (m[3]) cls = "tk-num";
    else if (m[4]) cls = "tk-dec";
    else {
      if (prev === "def") cls = "tk-fn";
      else if (prev === "class") cls = "tk-cls";
      else if (PY_KEYWORDS.has(t)) cls = "tk-kw";
      else if (t === "self" || t === "cls") cls = "tk-self";
      else if (PY_BUILTINS.has(t)) cls = "tk-bi";
      else if (/^\s*\(/.test(code.slice(re.lastIndex, re.lastIndex + 40))) cls = "tk-fn";
      prev = t;
    }
    if (!m[5]) prev = "";
    push(t, cls);
    last = re.lastIndex;
  }
  if (last < code.length) push(code.slice(last), "");
  return lines;
}
