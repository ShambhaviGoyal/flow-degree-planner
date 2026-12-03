export const validGroupVisibility = (value) =>
  value === "Public" || value === "Private";

export const canJoinGroup = (group) =>
  group?.visibility === "Public" &&
  group.is_member === false &&
  group.can_join !== false;

export const canViewGroupContent = (group) =>
  validGroupVisibility(group?.visibility) &&
  (group.visibility === "Public" || group.is_member === true) &&
  group.can_view_content !== false;

export const privateAdmissionMessage =
  "This is a private group. Group admin approval is required before you can join or view its content.";

export const admissionAction = (group) =>
  canJoinGroup(group)
    ? "join"
    : group?.visibility === "Private" &&
        group.is_member === false &&
        group.admission_state === "nonmember"
      ? "request"
      : null;

export function confirmedAdmission(result, id, action) {
  const group = result?.group;
  if (
    result?.success !== true ||
    result.group_id !== id ||
    group?.group_id !== id ||
    (action === "request"
      ? group.admission_state !== "pending" || group.is_member !== false
      : action === "join"
        ? group.admission_state !== "member" || group.is_member !== true
        : group.is_member !== false)
  )
    throw new Error(
      "The membership response is incomplete. Refresh and try again.",
    );
  return group;
}
