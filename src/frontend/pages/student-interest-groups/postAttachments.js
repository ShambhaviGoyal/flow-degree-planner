export const attachmentLimits = {
  count: 3,
  image: 2097152,
  pdf: 2097152,
  total: 6291456,
};
// Existing PDFs may predate the reduced new-upload policy.
const readablePDFLimit = 5242880;
const types = {
  jpg: "image/jpeg",
  jpeg: "image/jpeg",
  png: "image/png",
  webp: "image/webp",
  pdf: "application/pdf",
};
export function attachmentType(file) {
  return types[file.name?.split(".").at(-1)?.toLowerCase()] || null;
}
// Browser checks are guidance only. The backend validates actual content and dimensions.
export function validatePostAttachments(files) {
  if (files.length > attachmentLimits.count)
    return "Choose at most 3 attachments per post.";
  let total = 0;
  for (const file of files) {
    const type = attachmentType(file);
    if (!type) return `${file.name}: choose JPEG, PNG, WebP or PDF.`;
    if (!Number.isSafeInteger(file.size) || file.size < 1)
      return `${file.name}: empty files cannot be attached.`;
    if (
      file.size >
      (type === "application/pdf"
        ? attachmentLimits.pdf
        : attachmentLimits.image)
    )
      return `${file.name}: ${type === "application/pdf" ? "PDFs must be 2 MiB" : "images must be 2 MiB"} or smaller.`;
    total += file.size;
  }
  return total > attachmentLimits.total
    ? "Attachments must total 6 MiB or fewer."
    : "";
}
export function readableFileSize(bytes) {
  if (bytes < 1024) return `${bytes} bytes`;
  return bytes < 1048576
    ? `${(bytes / 1024).toFixed(1)} KiB`
    : `${(bytes / 1048576).toFixed(1)} MiB`;
}
export function postCreationOptions(groupId, body, files, csrfToken, signal) {
  const options = {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken },
    signal,
  };
  if (!files.length) return { ...options, json: { group_id: groupId, body } };
  const formData = new FormData();
  formData.append("group_id", String(groupId));
  formData.append("body", body);
  files.forEach((file) => formData.append("attachments[]", file, file.name));
  return { ...options, formData };
}
export function authorizedAttachmentURL(
  attachment,
  base = window.location.href,
) {
  if (
    !attachment ||
    !Number.isSafeInteger(attachment.attachment_id) ||
    attachment.attachment_id < 1 ||
    typeof attachment.url !== "string"
  )
    return null;
  try {
    const url = new URL(attachment.url, base);
    const controller = new URL(
      "../backend/controllers/interest-groups/attachments.php",
      base,
    );
    if (
      url.origin !== controller.origin ||
      url.pathname !== controller.pathname ||
      url.searchParams.get("attachment_id") !==
        String(attachment.attachment_id) ||
      url.username ||
      url.password
    )
      return null;
    return url.href;
  } catch {
    return null;
  }
}
export function validPostAttachment(attachment) {
  if (
    !authorizedAttachmentURL(attachment) ||
    typeof attachment.filename !== "string" ||
    !attachment.filename ||
    !Number.isSafeInteger(attachment.size_bytes) ||
    attachment.size_bytes < 1
  )
    return false;
  if (attachment.kind === "document")
    return (
      attachment.mime_type === "application/pdf" &&
      attachment.size_bytes <= readablePDFLimit
    );
  return (
    attachment.kind === "image" &&
    ["image/jpeg", "image/png", "image/webp"].includes(attachment.mime_type) &&
    attachment.size_bytes <= attachmentLimits.image &&
    Number.isInteger(attachment.width) &&
    attachment.width > 0 &&
    attachment.width <= 4096 &&
    Number.isInteger(attachment.height) &&
    attachment.height > 0 &&
    attachment.height <= 4096
  );
}
