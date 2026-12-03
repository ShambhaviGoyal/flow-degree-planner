export function photoError(file) {
  if (!file) return "";
  if (
    !["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
    !file.size ||
    file.size > 2 * 1024 * 1024
  )
    return "Choose a JPG, PNG or WebP image up to 2 MB.";
  return "";
}
export function profileDraft(profile) {
  return JSON.parse(JSON.stringify(profile));
}
export function linesToList(value) {
  return [
    ...new Map(
      value
        .split("\n")
        .map((v) => v.trim())
        .filter(Boolean)
        .map((v) => [v.toLocaleLowerCase(), v]),
    ).values(),
  ];
}
export async function saveProfile(draft, file, removePhoto, token) {
  const fields = new FormData();
  fields.append("action", "update_profile");
  fields.append("profile", JSON.stringify(draft));
  fields.append("removePhoto", removePhoto ? "1" : "0");
  if (file) fields.append("photo", file);
  const response = await fetch(
    new URL(
      "../backend/controllers/student-profile/student-profile.php",
      window.location.href,
    ),
    {
      method: "POST",
      credentials: "same-origin",
      headers: { "X-CSRF-Token": token },
      body: fields,
    },
  );
  let data;
  try {
    data = await response.json();
  } catch {
    throw new Error("The server could not read your update. Please try again.");
  }
  if (!response.ok || data.success === false) {
    const error = new Error(
      data.error || data.message || "Unable to save your profile.",
    );
    error.status = response.status;
    throw error;
  }
  return data;
}
