export const csvColumns = [
  "row_type",
  "course_code",
  "requirement_key",
  "requirement_name",
  "included_courses",
  "excluded_courses",
  "min_credits",
  "max_credits",
  "year_number",
  "semester",
];
export const maxCsvBytes = 1024 * 1024;
export function csvFileError(file) {
  if (!file) return "Choose a CSV file.";
  if (!/\.csv$/i.test(file.name))
    return "Choose a .csv file. Export your Numbers or Excel file as CSV first.";
  if (file.size === 0 || file.size > maxCsvBytes)
    return "Choose a nonempty CSV file no larger than 1 MB.";
  return "";
}
export async function requestProgramImport({
  file,
  name,
  degreeType,
  year,
  action,
  token,
  signal,
}) {
  const fields = new FormData();
  fields.append("file", file);
  for (const [key, value] of Object.entries({ name, degreeType, year, action }))
    fields.append(key, value);
  const response = await fetch(
    new URL(
      "../backend/controllers/degree-programs/import-csv.php",
      window.location.href,
    ),
    {
      method: "POST",
      credentials: "same-origin",
      headers: { "X-CSRF-Token": token },
      body: fields,
      signal,
    },
  );
  let data;
  try {
    data = await response.json();
  } catch {
    throw new Error(
      "The server could not read the upload. Check that the updated import PHP files are deployed and the server allows this file size.",
    );
  }
  if (!response.ok || data.success === false)
    throw new Error(data.message || "The CSV could not be imported.");
  return data;
}
