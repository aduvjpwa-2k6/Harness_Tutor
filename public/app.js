const params = new URLSearchParams(location.search);
const localId = params.get("s");
let meta = localId ? Store.get(localId) : null;
let chatLog = [];
let problems = [];
let creating = null;

if (!meta) {
  location.replace((window.APP_BASE_PATH || "") + "/sessions.php");
} else if (!("sid" in meta)) {
  // Phiên tạo từ phiên bản trước: id lúc đó chính là id phiên trên server
  meta = Store.update(localId, { sid: meta.id });
}

const LEVELS = [
  "Gia sư chỉ hỏi để làm rõ đề, chưa gợi ý cách giải.",
  "Gia sư nhắc khái niệm liên quan và chia nhỏ bài toán.",
  "Gia sư chỉ ra chỗ hoặc loại lỗi bằng câu hỏi.",
  "Gia sư có thể đưa giả mã hoặc khung hàm rỗng.",
  "Gia sư có thể đưa lời giải mẫu kèm giải thích.",
];
function setLevel(n) {
  n = Math.max(0, Math.min(4, Number(n) || 0));
  $("level").textContent = "L" + n;
  $("levelDesc").textContent = LEVELS[n];
  if (meta) meta = Store.update(localId, { level: n });
}

// Mức gợi ý và nút xin gợi ý chỉ có ở chế độ Gia sư AI; ẩn khi chọn Trợ lý AI.
function applyModeUI() {
  const tutor = ($("mode").value || (meta && meta.mode) || "tutor") === "tutor";
  $("messages").dataset.mode = tutor ? "tutor" : "coding";
  renderSuggestions();
  $("levelBox").hidden = !tutor;
  $("escalate").hidden = !tutor;
}

function showStatus() {
  $("status").textContent = meta.sid ? "Phiên: " + meta.sid : "Chưa bắt đầu";
}

// Dựng bảng từ danh sách cột + hàng; mỗi ô là {text, cls} hoặc chuỗi (dùng textContent nên an toàn).
function buildTable(headers, rows) {
  const t = document.createElement("table");
  t.className = "ttable";
  const tr = document.createElement("tr");
  headers.forEach((h) => { const th = document.createElement("th"); th.textContent = h; tr.appendChild(th); });
  t.appendChild(tr);
  rows.forEach((r) => {
    const row = document.createElement("tr");
    r.forEach((c) => {
      const td = document.createElement("td");
      const cell = typeof c === "object" ? c : { text: c };
      td.textContent = cell.text;
      if (cell.cls) td.className = cell.cls;
      row.appendChild(td);
    });
    t.appendChild(row);
  });
  return t;
}

function showStatement() {
  const p = problems.find((x) => x.id === meta.problem_id);
  const box = $("statement");
  box.textContent = p ? p.statement : "Chọn bài tập để xem nội dung.";
  if (p && Array.isArray(p.examples) && p.examples.length) {
    const h = document.createElement("p");
    h.className = "ex-title";
    h.textContent = "Ví dụ:";
    box.appendChild(h);
    box.appendChild(buildTable(["Input", "Output"], p.examples.map((e) => [{ text: e.input, cls: "mono" }, { text: e.output, cls: "mono" }])));
  }
}

// ---------- Hiệu ứng chờ ----------
const REDUCED = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

// Bong bóng "AI đang trả lời": ba chấm nhảy + dòng trạng thái đổi theo thời gian.
function showTyping(tutor) {
  hideTyping();
  const steps = tutor
    ? ["Gia sư đang đọc câu hỏi của em", "Đang chạy thử mã của em", "Đang tra cứu tài liệu", "Đang soạn gợi ý phù hợp mức hiện tại"]
    : ["Đang đọc yêu cầu", "Đang chạy thử mã", "Đang tra cứu tài liệu", "Đang soạn câu trả lời"];
  const div = document.createElement("div");
  div.className = "msg assistant typing";
  div.id = "typing";
  div.setAttribute("role", "status");
  div.innerHTML = '<span class="dots"><i></i><i></i><i></i></span><span class="typing-text"></span>';
  const label = div.querySelector(".typing-text");
  let i = 0;
  label.textContent = steps[0];
  div._timer = setInterval(() => { i = Math.min(i + 1, steps.length - 1); label.textContent = steps[i]; }, 2500);
  $("messages").appendChild(makeRow("assistant", div));
  $("messages").scrollTop = $("messages").scrollHeight;
}
function hideTyping() {
  const t = $("typing");
  if (t) { clearInterval(t._timer); (t.closest(".row") || t).remove(); }
}

// Trạng thái nút đang chạy (xoay vòng + khóa nút)
function setBusy(btn, busy, label) {
  if (busy) { btn.dataset.label = btn.textContent; btn.textContent = label; btn.classList.add("busy"); btn.disabled = true; }
  else { btn.textContent = btn.dataset.label || btn.textContent; btn.classList.remove("busy"); btn.disabled = false; }
}

// Khung "đang chạy test": vòng xoay + thanh tiến trình chạy dần
function showRunning(text) {
  const box = $("grade");
  box.className = "grade grade-running";
  box.innerHTML = '<div class="runbox"><span class="spinner"></span><span class="run-text"></span></div><div class="bar"><i></i></div>';
  box.querySelector(".run-text").textContent = text;
  box.hidden = false;
  $("output").hidden = true;
}

// Kết quả nộp bài: xanh (đạt hết), vàng (đạt test công khai, sai test ẩn), đỏ (sai test công khai).
async function renderGrade(d) {
  const box = $("grade");
  box.replaceChildren();
  const pubs = Array.isArray(d.public_tests) ? d.public_tests : [];
  const sysErr = ["no_testcases", "sandbox_disabled", "sandbox_error", "rejected", "output_limit"].includes(d.status);
  let kind, msg;
  if (d.status === "passed") { kind = "ok"; msg = "Đạt tất cả test!"; }
  else if (sysErr || !pubs.length) { kind = "warn"; msg = d.message || "Chưa chấm được: " + d.status; }
  else {
    const failed = pubs.filter((t) => !t.passed).length;
    if (failed === 0) { kind = "hidden"; msg = "Mã của bạn chưa đạt một hoặc nhiều test ẩn."; }
    else { kind = "bad"; msg = "Mã của bạn chưa đạt " + failed + "/" + pubs.length + " test công khai."; }
  }
  box.className = "grade grade-" + kind;
  if (pubs.length && !sysErr) {
    const rows = pubs.map((t) => [
      { text: t.passed ? "✔" : "✖", cls: t.passed ? "mark okmark" : "mark badmark" },
      { text: t.input !== undefined ? t.input : "", cls: "mono" },
      { text: t.expected, cls: "mono" },
      { text: t.passed ? t.actual : ((t.status && t.status !== "ok" && t.stderr) ? t.stderr : t.actual) || (t.status && t.status !== "ok" ? t.status : "(không có đầu ra)"), cls: "mono got" },
      { text: t.passed ? "✔" : "✖", cls: t.passed ? "mark okmark" : "mark badmark" },
    ]);
    const tbl = buildTable(["", "Input", "Expected", "Got", ""], rows);
    box.appendChild(tbl);
    // Hiện lần lượt từng test: mỗi hàng trượt vào rồi dấu ✔/✖ bật ra.
    if (!REDUCED) {
      const trs = [...tbl.querySelectorAll("tr")].slice(1);
      trs.forEach((tr) => tr.classList.add("row-wait"));
      for (const tr of trs) {
        tr.classList.remove("row-wait");
        tr.classList.add("row-in");
        await sleep(220);
      }
    }
  }
  const m = document.createElement("p");
  m.className = "grade-msg" + (REDUCED ? "" : " pop");
  m.textContent = msg;
  box.appendChild(m);
  box.hidden = false;
  $("output").hidden = true;
}

// Tạo phiên trên server khi cần (lần thao tác đầu tiên hoặc sau khi đổi chế độ/bài tập)
async function ensureSession() {
  if (meta.sid) return meta.sid;
  if (!creating) {
    creating = api("sessions", { mode: meta.mode, problem_id: meta.problem_id || null, learner_id: LEARNER_ID })
      .then((d) => {
        meta = Store.update(localId, { sid: d.session_id });
        showStatus();
        return d.session_id;
      })
      .finally(() => { creating = null; });
  }
  return creating;
}

function onConfigChange() {
  const modeChanged = (meta && meta.mode) !== $("mode").value;
  meta = Store.update(localId, { mode: $("mode").value, problem_id: $("problem").value || null, sid: null });
  setLevel(0);
  applyModeUI();
  showStatement();
  showStatus();
  if (modeChanged) greetForMode();
}

// Dựng một dòng chat: ảnh đại diện + (nhãn tên) + bong bóng.
function makeRow(role, bubble) {
  const coding = $("messages").dataset.mode === "coding";
  const row = document.createElement("div");
  row.className = "row r-" + role;
  const av = document.createElement("img");
  av.className = "av";
  av.alt = "";
  av.src = "assets/avatar-" + (role === "user" ? "user" : coding ? "coding" : "tutor") + ".png";
  const col = document.createElement("div");
  col.className = "col";
  if (role === "assistant") {
    const pill = document.createElement("span");
    pill.className = "pill";
    pill.textContent = (coding ? "✦ Trợ lý AI" : "🎓 Gia Sư AI");
    col.appendChild(pill);
  }
  col.appendChild(bubble);
  row.append(av, col);
  return row;
}

const GREETINGS = {
  tutor: "Xin chào! Tôi là Gia Sư AI.\nBạn cần mình hỗ trợ điều gì hôm nay?",
  coding: "Chào bạn! Mình là Trợ lý AI.\nRất vui được đồng hành cùng bạn! 💚",
};
const SUGGESTIONS = [
  "Em nên bắt đầu giải bài này từ đâu?",
  "Giải thích giúp em đề bài này nói gì",
  "Bài này em nên dùng vòng lặp hay điều kiện?",
  "Cho em một ví dụ nhỏ để hiểu đề",
  "Code của em đang sai ở đâu?",
  "Em nên kiểm tra những trường hợp đặc biệt nào?",
];

function currentMode() {
  return ($("mode").value || (meta && meta.mode) || "tutor") === "coding" ? "coding" : "tutor";
}

// Gợi ý câu hỏi: chỉ hiện ở chế độ Gia sư AI; bấm vào là gửi luôn.
function renderSuggestions() {
  const box = $("suggest");
  if (!box) return;
  box.hidden = currentMode() !== "tutor";
  if (box.dataset.ready) return;
  box.dataset.ready = "1";
  SUGGESTIONS.forEach((q) => {
    const b = document.createElement("button");
    b.type = "button";
    b.className = "chip";
    b.textContent = q;
    b.onclick = () => {
      if ($("send").disabled) return;
      $("message").value = q;
      $("send").click();
    };
    box.appendChild(b);
  });
}

// Lời chào theo chế độ. Nếu cuộc trò chuyện mới chỉ có lời chào thì thay lời chào cũ.
function greetForMode() {
  const onlyGreeting = chatLog.length === 0 || (chatLog.length === 1 && Object.values(GREETINGS).includes(chatLog[0].text));
  if (onlyGreeting) { chatLog = []; $("messages").innerHTML = ""; }
  addMessage("assistant", GREETINGS[currentMode()]);
}

function addMessage(role, text, save = true) {
  const div = document.createElement("div");
  div.className = "msg " + role;
  if (role === "assistant") { div.classList.add("md"); div.innerHTML = renderMarkdown(text); }
  else div.textContent = text;
  $("messages").appendChild(makeRow(role, div));
  $("messages").scrollTop = $("messages").scrollHeight;
  if (save) {
    chatLog.push({ role, text });
    Store.saveChat(localId, chatLog);
  }
}

function saveWork() {
  Store.saveWork(localId, { code: $("code").value, stdin: $("stdin").value });
}

async function loadProblems() {
  const data = await api("problems");
  problems = data.problems;
  const select = $("problem");
  problems.forEach((p) => {
    const o = document.createElement("option");
    o.value = p.id;
    o.textContent = p.title;
    select.appendChild(o);
  });
  select.value = meta.problem_id || "";
  showStatement();
}

function initSession() {
  $("sessTitle").textContent = meta.title;
  setLevel(meta.sid ? meta.level : 0);
  $("mode").value = meta.mode || "tutor";
  applyModeUI();
  showStatus();
  $("mode").addEventListener("change", onConfigChange);
  $("problem").addEventListener("change", onConfigChange);

  const work = Store.work(localId);
  $("code").value = work.code || "";
  if (window.refreshCodeEditor) refreshCodeEditor();
  $("stdin").value = work.stdin || "";
  $("code").addEventListener("input", saveWork);
  $("stdin").addEventListener("input", saveWork);

  chatLog = Store.chat(localId);
  if (chatLog.length) {
    chatLog.forEach((m) => addMessage(m.role, m.text, false));
  } else {
    addMessage("assistant", GREETINGS[currentMode()]);
  }
}

$("send").onclick = async () => {
  const message = $("message").value.trim();
  if (!message) return;
  addMessage("user", message);
  $("message").value = "";
  $("send").disabled = true;
  showTyping(meta.mode === "tutor");
  try {
    const sid = await ensureSession();
    const d = await api("sessions/" + sid + "/messages", { message, code: $("code").value });
    const citations = Array.isArray(d.citations) ? d.citations : [];
    // Đổi mọi mã chunk_... (một mã, nhiều mã trong cùng ngoặc, hoặc mã đứng trơ) thành số [1], [2]...
    const cited = [];
    const toNums = (text) => {
      const nums = [];
      (text.match(/chunk_[A-Za-z0-9-]+/g) || []).forEach((id) => {
        const i = citations.findIndex((x) => x.id === id);
        if (i < 0) return;                       // mã lạ: bỏ
        if (!cited.includes(i)) cited.push(i);
        if (!nums.includes(i + 1)) nums.push(i + 1);
      });
      return nums.length ? " [" + nums.join(", ") + "]" : "";
    };
    const reply = String(d.reply)
      .replace(/\s*\[[^\]\n]*chunk_[^\]\n]*\]/g, toNums)   // nhóm trong ngoặc vuông
      .replace(/\s*\(?chunk_[A-Za-z0-9-]+\)?/g, toNums);       // mã còn sót, không có ngoặc vuông
    hideTyping();
    // Hệ thống tự nâng/hạ mức theo tiến độ của người học: báo cho người học biết trước khi hiện câu trả lời.
    if (d.level_changed) {
      const up = d.level_direction === "up";
      addMessage("assistant", (up ? "Mình thấy em đang bị kẹt" : "Em đang tiến bộ rất tốt") + (d.level_reason ? " (" + d.level_reason + ")" : "") + ", nên mức gợi ý " + (up ? "tăng" : "giảm") + " lên/xuống L" + d.hint_level + ".");
    }
    addMessage("assistant", reply);
    setLevel(d.hint_level);
    $("citations").textContent = cited.length
      ? "Nguồn: " + cited.map((i) => "[" + (i + 1) + "] " + citations[i].title + ", trang " + citations[i].page).join(" · ")
      : (citations.length ? "Tài liệu liên quan: " + citations.map((x, i) => "[" + (i + 1) + "] " + x.title + ", trang " + x.page).join(" · ") : "Không tìm thấy đoạn tài liệu phù hợp.");
  } catch (e) {
    hideTyping();
    addMessage("assistant", "Lỗi: " + e.message);
  } finally {
    hideTyping();
    $("send").disabled = false;
  }
};
$("message").addEventListener("keydown", (e) => {
  if (e.key === "Enter" && !e.shiftKey) {
    e.preventDefault();
    $("send").click();
  }
});
$("run").onclick = async () => {
  setBusy($("run"), true, "Đang chạy…");
  showRunning("Đang chạy chương trình của em…");
  try {
    const sid = await ensureSession();
    const [d] = await Promise.all([api("sessions/" + sid + "/run", { code: $("code").value, stdin: $("stdin").value }), sleep(REDUCED ? 0 : 500)]);
    $("grade").hidden = true;
    $("output").hidden = false;
    $("output").textContent = [d.status, d.stdout, d.stderr].filter(Boolean).join("\n") || "Không có đầu ra.";
  } catch (e) {
    $("grade").hidden = true;
    $("output").hidden = false;
    $("output").textContent = e.message;
  } finally {
    setBusy($("run"), false);
  }
};
$("submit").onclick = async () => {
  setBusy($("submit"), true, "Đang chấm…");
  showRunning("Đang chạy các test case…");
  $("score").textContent = "Đang chấm…";
  try {
    const sid = await ensureSession();
    const [d] = await Promise.all([api("sessions/" + sid + "/submit", { code: $("code").value }), sleep(REDUCED ? 0 : 700)]);
    $("score").textContent = d.passed + "/" + d.total + " (" + d.status + ")";
    await renderGrade(d);
    if (d.hint_level !== undefined) {
      setLevel(d.hint_level);
      if (d.hint_changed) addMessage("assistant", "Bài chưa đạt, mức gợi ý đã tăng lên L" + d.hint_level + ". Em hỏi tiếp để gia sư gợi ý chi tiết hơn nhé.");
    }
  } catch (e) {
    $("grade").hidden = true;
    $("output").hidden = false;
    $("output").textContent = e.message;
    $("score").textContent = "Chưa chấm";
  } finally {
    setBusy($("submit"), false);
  }
};

$("escalate").onclick = async () => {
  const reason = ($("message").value.trim() || prompt("Em đã thử gì và đang vướng ở đâu? (viết rõ giúp gia sư, ít nhất 25 ký tự)") || "").trim();
  if (!reason) return;
  try {
    const sid = await ensureSession();
    const before = Number($("level").textContent.slice(1));
    const d = await api("sessions/" + sid + "/escalate", { reason });
    setLevel(d.hint_level);
    addMessage("assistant", d.hint_level > before
      ? "Đã tăng mức gợi ý lên L" + d.hint_level + ". Em hỏi tiếp nhé."
      : "Chưa đủ điều kiện để tăng mức. Em hãy nộp bài ít nhất một lần, hoặc mô tả rõ em đã thử gì (từ 25 ký tự trở lên).");
  } catch (e) {
    addMessage("assistant", "Lỗi: " + e.message);
  }
};

if (meta) {
  initSession();
  loadProblems().catch((e) => console.error(e));
}

// ===== Resize khung chat (cạnh trái, cạnh dưới, góc dưới-trái) =====
const layout = document.querySelector(".layout");
const editor = document.querySelector(".editor");
const chat = document.querySelector(".chat");
const messagesBox = $("messages");
const cotDeBai = layout.children[0];

const MIN_EDITOR = 300;
const MIN_CHAT = 360;
const MIN_DE_BAI = 220;
const MIN_CAO = 250;

function batKeo(handle, keoNgang, keoDoc) {
  let x0, y0, wDeBai, wEditor, wChat, hMsg;

  handle.addEventListener("pointerdown", (e) => {
    if (e.button !== 0) return;
    const manHinhNho = window.innerWidth <= 1050;
    if (keoNgang && manHinhNho && !keoDoc) return;

    x0 = e.clientX;
    y0 = e.clientY;
    wDeBai = cotDeBai.offsetWidth;
    wEditor = editor.offsetWidth;
    wChat = chat.offsetWidth;
    hMsg = messagesBox.offsetHeight;

    handle.setPointerCapture(e.pointerId);
    handle.classList.add("dragging");
    document.body.style.userSelect = "none";
    e.preventDefault();
  });

  handle.addEventListener("pointermove", (e) => {
    if (!handle.hasPointerCapture(e.pointerId)) return;

    // Kéo ngang: Chat tăng thì Editor giảm, tổng không đổi, Đề bài giữ nguyên
    if (keoNgang && window.innerWidth > 1050) {
      const tong = wEditor + wChat;
      let chatMoi = wChat + (x0 - e.clientX);
      chatMoi = Math.max(MIN_CHAT, Math.min(chatMoi, tong - MIN_EDITOR));
      const editorMoi = tong - chatMoi;

      layout.style.gridTemplateColumns =
        `minmax(${MIN_DE_BAI}px, ${wDeBai}fr) ` +
        `minmax(${MIN_EDITOR}px, ${editorMoi}fr) ` +
        `minmax(${MIN_CHAT}px, ${chatMoi}fr)`;
    }

    // Kéo dọc: chỉ đổi chiều cao vùng tin nhắn, panel khác không bị ảnh hưởng
    if (keoDoc) {
      const maxCao = window.innerHeight * 0.9;
      const caoMoi = Math.max(MIN_CAO, Math.min(hMsg + (e.clientY - y0), maxCao));
      messagesBox.style.height = caoMoi + "px";
    }
  });

  const ketThuc = (e) => {
    if (handle.hasPointerCapture(e.pointerId)) handle.releasePointerCapture(e.pointerId);
    handle.classList.remove("dragging");
    document.body.style.userSelect = "";
  };
  handle.addEventListener("pointerup", ketThuc);
  handle.addEventListener("pointercancel", ketThuc);
}

batKeo(document.querySelector(".resize-left"), true, false);
batKeo(document.querySelector(".resize-bottom"), false, true);
batKeo(document.querySelector(".resize-corner"), true, true);

// Khi đổi kích thước cửa sổ: về lại bố cục responsive để không bị tràn viền
window.addEventListener("resize", () => {
  if (window.innerWidth <= 1050) layout.style.gridTemplateColumns = "";
});