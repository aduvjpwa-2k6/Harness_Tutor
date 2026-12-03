function renderList() {
  const box = $("list");
  const items = Store.list();
  box.innerHTML = "";
  if (!items.length) {
    box.innerHTML = '<div class="empty">Chưa có phiên nào. Hãy tạo phiên mới ở trên.</div>';
    return;
  }
  items.forEach((s) => {
    const row = document.createElement("div");
    row.className = "item";
    const info = document.createElement("div");
    info.className = "info";
    const t = document.createElement("div");
    t.className = "t";
    t.textContent = s.title;
    const m = document.createElement("div");
    m.className = "m";
    m.textContent = fmtTime(s.createdAt);
    info.append(t, m);
    info.onclick = () => (location.href = (window.APP_BASE_PATH || "") + "/learn.php?s=" + encodeURIComponent(s.id));
    const del = document.createElement("button");
    del.className = "del";
    del.title = "Xoá khỏi danh sách";
    del.textContent = "✕";
    del.onclick = () => {
      if (confirm("Xoá phiên này khỏi danh sách?")) { Store.remove(s.id); renderList(); }
    };
    row.append(info, del);
    box.appendChild(row);
  });
}

$("create").onclick = () => {
  const now = Date.now();
  const title = $("title").value.trim() || "Phiên " + fmtTime(now);
  const id = Store.newId();
  Store.add({ id, title, mode: "tutor", problem_id: null, sid: null, createdAt: now });
  location.href = (window.APP_BASE_PATH || "") + "/learn.php?s=" + encodeURIComponent(id);
};

renderList();