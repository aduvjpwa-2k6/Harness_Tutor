// Trình soạn mã: số dòng + tô màu cú pháp + gợi ý tự hoàn thành.
// Cách làm: textarea trong suốt nằm đè lên một <pre> đã tô màu; menu gợi ý là một <div> nổi (position: fixed).
(function () {
  const ta = document.getElementById("code");
  const hl = document.getElementById("hl");
  const gut = document.getElementById("gutter");
  if (!ta || !hl || !gut) return;

  /* ---------- số dòng + tô màu ---------- */
  function update() {
    const lines = highlightPython(ta.value);
    hl.innerHTML = lines.join("\n") + "\n";
    gut.textContent = lines.map((_, i) => i + 1).join("\n");
    gut.style.minWidth = String(lines.length).length + 2 + "ch";
    sync();
  }
  function sync() {
    hl.scrollTop = ta.scrollTop;
    hl.scrollLeft = ta.scrollLeft;
    gut.scrollTop = ta.scrollTop;
    if (menu.open) place();
  }
  function insert(text) {
    ta.focus();
    if (!document.execCommand("insertText", false, text)) {   // execCommand giữ được Ctrl+Z; dự phòng nếu bị chặn
      ta.setRangeText(text, ta.selectionStart, ta.selectionEnd, "end");
      ta.dispatchEvent(new Event("input", { bubbles: true }));
    }
  }

  /* ---------- kho gợi ý (chỉ cú pháp Python chung, không chứa lời giải bài nào) ---------- */
  // $0 là vị trí con trỏ sau khi chèn.
  const S = (label, kind, insert, detail) => ({ label, kind, insert, detail });
  const ITEMS = [
    S("input", "hàm", "input()", "nhập một dòng từ bàn phím"),
    S("print", "hàm", "print($0)", "in ra màn hình"),
    S("int", "hàm", "int($0)", "đổi sang số nguyên"),
    S("float", "hàm", "float($0)", "đổi sang số thực"),
    S("str", "hàm", "str($0)", "đổi sang chuỗi"),
    S("list", "hàm", "list($0)", "tạo danh sách"),
    S("len", "hàm", "len($0)", "độ dài"),
    S("range", "hàm", "range($0)", "dãy số nguyên liên tiếp"),
    S("sum", "hàm", "sum($0)", "tính tổng"),
    S("max", "hàm", "max($0)", "giá trị lớn nhất"),
    S("min", "hàm", "min($0)", "giá trị nhỏ nhất"),
    S("abs", "hàm", "abs($0)", "giá trị tuyệt đối"),
    S("sorted", "hàm", "sorted($0)", "danh sách đã sắp xếp"),
    S("map", "hàm", "map($0)", "áp dụng hàm cho từng phần tử"),
    S("enumerate", "hàm", "enumerate($0)", "duyệt kèm chỉ số"),
    S("zip", "hàm", "zip($0)", "ghép các dãy"),
    S("round", "hàm", "round($0)", "làm tròn"),
    S("set", "hàm", "set($0)", "tập hợp"),
    S("dict", "hàm", "dict($0)", "từ điển"),
    S("tuple", "hàm", "tuple($0)", "bộ giá trị"),
    S("for", "cấu trúc", "for i in range($0):\n    ", "vòng lặp for"),
    S("while", "cấu trúc", "while $0:\n    ", "vòng lặp while"),
    S("if", "cấu trúc", "if $0:\n    ", "rẽ nhánh if"),
    S("elif", "cấu trúc", "elif $0:\n    ", "nhánh elif"),
    S("else", "cấu trúc", "else:\n    $0", "nhánh else"),
    S("def", "cấu trúc", "def $0():\n    ", "định nghĩa hàm"),
    S("class", "cấu trúc", "class $0:\n    ", "định nghĩa lớp"),
    S("try", "cấu trúc", "try:\n    $0\nexcept:\n    ", "bắt lỗi try/except"),
    S("return", "từ khóa", "return $0", "trả về giá trị"),
    S("import", "từ khóa", "import $0", "nhập thư viện"),
    S("break", "từ khóa", "break", "thoát vòng lặp"),
    S("continue", "từ khóa", "continue", "bỏ qua lượt lặp này"),
    S("pass", "từ khóa", "pass", "không làm gì"),
    S("True", "từ khóa", "True", ""),
    S("False", "từ khóa", "False", ""),
    S("None", "từ khóa", "None", ""),
    S("and", "từ khóa", "and", ""),
    S("or", "từ khóa", "or", ""),
    S("not", "từ khóa", "not", ""),
    S("in", "từ khóa", "in", ""),
  ];
  const METHODS = [
    ["split", "split($0)", "tách chuỗi"], ["strip", "strip()", "bỏ khoảng trắng hai đầu"], ["join", "join($0)", "nối các phần tử"],
    ["append", "append($0)", "thêm vào cuối danh sách"], ["extend", "extend($0)", "nối thêm danh sách"], ["pop", "pop($0)", "lấy phần tử ra"],
    ["insert", "insert($0)", "chèn phần tử"], ["remove", "remove($0)", "xóa phần tử"], ["sort", "sort()", "sắp xếp tại chỗ"],
    ["reverse", "reverse()", "đảo ngược"], ["count", "count($0)", "đếm số lần xuất hiện"], ["index", "index($0)", "vị trí phần tử"],
    ["upper", "upper()", "chữ hoa"], ["lower", "lower()", "chữ thường"], ["replace", "replace($0)", "thay thế"],
    ["startswith", "startswith($0)", "bắt đầu bằng"], ["endswith", "endswith($0)", "kết thúc bằng"], ["format", "format($0)", "định dạng chuỗi"],
    ["items", "items()", "các cặp khóa-giá trị"], ["keys", "keys()", "các khóa"], ["values", "values()", "các giá trị"], ["get", "get($0)", "lấy theo khóa"],
  ].map(([label, insert, detail]) => S(label, "phương thức", insert, detail));
  const KNOWN = new Set(ITEMS.map((x) => x.label));

  /* ---------- menu gợi ý ---------- */
  const menuEl = document.createElement("div");
  menuEl.className = "ac-menu";
  menuEl.hidden = true;
  document.body.appendChild(menuEl);
  const menu = { open: false, items: [], index: 0, start: 0, end: 0 };
  let accepting = false;
  let composing = false;   // bộ gõ (vd. tiếng Việt Telex) đang ở trạng thái soạn chữ

  // Đang ở trong chuỗi hoặc chú thích (xét riêng dòng hiện tại) thì không gợi ý.
  function inStringOrComment(lineBefore) {
    let q = "";
    for (let i = 0; i < lineBefore.length; i++) {
      const c = lineBefore[i];
      if (q) { if (c === "\\") i++; else if (c === q) q = ""; }
      else if (c === "#") return true;
      else if (c === '"' || c === "'") q = c;
    }
    return !!q;
  }

  // Vị trí con trỏ: khi bộ gõ đang soạn chữ, một số bộ gõ báo vùng chọn bao cả chữ đang soạn -> lấy điểm cuối.
  function caretPos() { return composing ? ta.selectionEnd : ta.selectionStart; }

  function candidates(manual) {
    const pos = caretPos();
    if (!composing && ta.selectionStart !== ta.selectionEnd) return null;
    const text = ta.value;
    const before = text.slice(0, pos);
    const lineBefore = before.slice(before.lastIndexOf("\n") + 1);
    if (inStringOrComment(lineBefore)) return null;
    if (/\w/.test(text.charAt(pos))) return null;                 // con trỏ đang nằm giữa một từ
    const word = (before.match(/[A-Za-z_]\w*$/) || [""])[0];
    if (!word && !manual) return null;
    if (word.length < 2 && !manual) return null;
    const start = pos - word.length;
    const afterDot = text.charAt(start - 1) === ".";
    const low = word.toLowerCase();
    let pool;
    if (afterDot) pool = METHODS;
    else {
      const vars = [];
      const seen = new Set();
      (text.match(/[A-Za-z_]\w*/g) || []).forEach((w) => {
        if (w !== word && !KNOWN.has(w) && !seen.has(w) && !PY_KEYWORDS.has(w) && !PY_BUILTINS.has(w)) { seen.add(w); vars.push(S(w, "biến", w, "")); }
      });
      pool = vars.concat(ITEMS);
    }
    const list = pool.filter((it) => it.label.toLowerCase().startsWith(low) && it.insert.replace("$0", "") !== word).slice(0, 8);
    return list.length ? { list, start, end: pos } : null;
  }

  function show(manual) {
    const c = candidates(manual);
    if (!c) return hide();
    menu.items = c.list; menu.start = c.start; menu.end = c.end; menu.index = 0; menu.open = true;
    render();
    place();
  }
  function hide() {
    if (!menu.open) return;
    menu.open = false;
    menuEl.hidden = true;
  }
  function render() {
    menuEl.replaceChildren();
    menu.items.forEach((it, i) => {
      const row = document.createElement("div");
      row.className = "ac-item" + (i === menu.index ? " sel" : "");
      const name = document.createElement("span");
      name.className = "ac-name";
      const typed = menu.end - menu.start;
      const b = document.createElement("b");
      b.textContent = it.label.slice(0, typed);
      name.append(b, it.label.slice(typed));
      const prev = document.createElement("span");
      prev.className = "ac-prev";
      const pv = it.insert.split("\n")[0].replace("$0", "…").trim();
      prev.textContent = pv === it.label ? "" : pv;
      const kind = document.createElement("span");
      kind.className = "ac-kind";
      kind.textContent = it.detail ? it.kind + " · " + it.detail : it.kind;
      row.append(name, prev, kind);
      row.addEventListener("mousedown", (e) => { e.preventDefault(); accept(it); });
      menuEl.appendChild(row);
    });
    menuEl.hidden = false;
  }
  function metrics() {
    const cs = getComputedStyle(ta);
    const c = metrics.cv || (metrics.cv = document.createElement("canvas").getContext("2d"));
    c.font = cs.fontStyle + " " + cs.fontWeight + " " + cs.fontSize + " " + cs.fontFamily;
    return { cw: c.measureText("0".repeat(100)).width / 100, lh: parseFloat(cs.lineHeight) || 21, pl: parseFloat(cs.paddingLeft) || 0, pt: parseFloat(cs.paddingTop) || 0 };
  }
  // Đặt menu ngay dưới con trỏ (hoặc phía trên nếu sát đáy màn hình).
  function place() {
    const m = metrics();
    const before = ta.value.slice(0, caretPos()).split("\n");
    const line = before.length - 1;
    let col = 0;
    for (const ch of before[line]) col = ch === "\t" ? col + 4 - (col % 4) : col + 1;
    const r = ta.getBoundingClientRect();
    let x = r.left + m.pl + col * m.cw - ta.scrollLeft;
    let y = r.top + m.pt + (line + 1) * m.lh - ta.scrollTop;
    if (y < r.top || y > r.bottom + 4 || x < r.left || x > r.right) return hide();   // con trỏ đã cuộn ra ngoài khung
    const mh = menuEl.offsetHeight, mw = menuEl.offsetWidth;
    if (y + mh > window.innerHeight - 8) y = Math.max(8, y - m.lh - mh);
    x = Math.max(8, Math.min(x, window.innerWidth - mw - 8));
    menuEl.style.left = x + "px";
    menuEl.style.top = y + "px";
  }
  function move(d) {
    menu.index = (menu.index + d + menu.items.length) % menu.items.length;
    render();
    place();
  }
  function accept(it) {
    if (composing) {                          // chốt chữ đang soạn của bộ gõ rồi mới chèn, tránh làm hỏng IME
      const keep = { start: menu.start, end: menu.end };
      composing = false;
      ta.blur();
      ta.focus();
      menu.start = keep.start; menu.end = keep.end;
    }
    accepting = true;
    const lineStart = ta.value.lastIndexOf("\n", menu.start - 1) + 1;
    const indent = ta.value.slice(lineStart).match(/^[ \t]*/)[0];
    let text = it.insert.split("\n").join("\n" + indent);
    const at = text.indexOf("$0");
    text = text.replace("$0", "");
    ta.focus();
    ta.setSelectionRange(menu.start, menu.end);
    insert(text);
    const caret = menu.start + (at >= 0 ? at : text.length);
    ta.setSelectionRange(caret, caret);
    accepting = false;
    hide();
    update();
  }

  /* ---------- sự kiện ---------- */
  // Chẩn đoán: trong Console gõ  localStorage.acDebug = "1"  rồi tải lại trang để xem từng sự kiện bàn phím/bộ gõ.
  const debug = (() => { try { return localStorage.getItem("acDebug") === "1"; } catch (e) { return false; } })();
  const log = (name, e) => { if (debug) console.log("[gợi ý]", name, { type: e && e.inputType, data: e && e.data, key: e && e.key, composing, sel: [ta.selectionStart, ta.selectionEnd], menu: menu.open, value: ta.value.slice(-20) }); };

  ta.addEventListener("input", (e) => {
    log("input", e);
    update();
    if (accepting) return;
    const typing = e.inputType === "insertText" && e.data && /[\w.]/.test(e.data);
    const composingAscii = e.inputType === "insertCompositionText";   // bộ gõ tiếng Việt đang bật: chữ đi qua kênh "đang soạn"
    if (typing || composingAscii) show(false);                         // không gợi ý khi xóa hoặc dán
    else if (menu.open) show(false);
  });
  ta.addEventListener("compositionstart", (e) => { composing = true; log("compositionstart", e); });
  ta.addEventListener("compositionupdate", (e) => { composing = true; log("compositionupdate", e); setTimeout(() => { if (!accepting) show(false); }, 0); });
  ta.addEventListener("compositionend", (e) => { composing = false; log("compositionend", e); });
  // Dự phòng cho bộ gõ không phát sự kiện input chuẩn: sau mỗi phím chữ/số/dấu chấm (hoặc phím do bộ gõ xử lý "Process") thì kiểm tra lại.
  ta.addEventListener("keyup", (e) => {
    log("keyup", e);
    if (accepting) return;
    if ((e.key.length === 1 && /[\w.]/.test(e.key)) || e.key === "Process") setTimeout(() => { if (!accepting) show(false); }, 0);
  });
  ta.addEventListener("scroll", sync);
  ta.addEventListener("blur", hide);
  ta.addEventListener("mousedown", hide);
  window.addEventListener("resize", hide);

  ta.addEventListener("keydown", (e) => {
    if (menu.open) {
      if (e.key === "ArrowDown") { e.preventDefault(); return move(1); }
      if (e.key === "ArrowUp") { e.preventDefault(); return move(-1); }
      if ((e.key === "Tab" && !e.shiftKey) || e.key === "Enter") { e.preventDefault(); return accept(menu.items[menu.index]); }
      if (e.key === "Escape") { e.preventDefault(); return hide(); }
      if (["ArrowLeft", "ArrowRight", "Home", "End", "PageUp", "PageDown"].includes(e.key)) hide();
    }
    if (e.key === " " && e.ctrlKey) { e.preventDefault(); return show(true); }   // Ctrl+Space: mở gợi ý thủ công
    if (e.key === "Tab") {
      e.preventDefault();
      if (e.shiftKey) {                       // Shift+Tab: bớt tối đa 4 dấu cách đầu dòng hiện tại
        const pos = ta.selectionStart;
        const start = ta.value.lastIndexOf("\n", pos - 1) + 1;
        const lead = ta.value.slice(start).match(/^ {1,4}/);
        if (lead) {
          ta.setSelectionRange(start, start + lead[0].length);
          if (!document.execCommand("delete")) ta.setRangeText("", start, start + lead[0].length, "start");
          ta.dispatchEvent(new Event("input", { bubbles: true }));
        }
      } else insert("    ");
      return;
    }
    if (e.key === "Enter" && !e.shiftKey && !e.ctrlKey && !e.metaKey && !e.altKey && ta.selectionStart === ta.selectionEnd) {
      const before = ta.value.slice(0, ta.selectionStart);
      const line = before.slice(before.lastIndexOf("\n") + 1);
      const indent = line.match(/^[ \t]*/)[0] + (/:\s*$/.test(line) ? "    " : "");
      if (indent) { e.preventDefault(); insert("\n" + indent); }   // giữ thụt lề, thêm 4 dấu cách sau dấu ":"
    }
  });

  window.refreshCodeEditor = update;
  update();
})();
