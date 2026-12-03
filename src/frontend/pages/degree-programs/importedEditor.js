export const importedEditorEndpoint =
  "controllers/degree-programs/imported-editor.php";

export async function openImportedFlowsheet(request, key) {
  const session = await request(importedEditorEndpoint);
  const result = await request(importedEditorEndpoint, {
    method: "POST",
    headers: { "X-CSRF-Token": session.csrfToken },
    fields: { action: "program", key },
  });
  if (!Number.isSafeInteger(result.programId) || result.programId < 1)
    throw new Error("The imported program could not be opened in the editor.");
  return `#/edit-degree-program?id=${result.programId}`;
}

export const catalogCode = (value) =>
  String(value).replace(/\s+/g, "").toUpperCase();
export function pendingImportMatches(imported, catalog, query = "") {
  const existing = new Set(catalog.map((c) => catalogCode(c.courseCode)));
  const search = query.trim().toLowerCase();
  return imported.filter(
    (c) =>
      !existing.has(catalogCode(c.courseCode)) &&
      `${c.courseCode} ${c.title} ${c.sourceProgram}`
        .toLowerCase()
        .includes(search),
  );
}
