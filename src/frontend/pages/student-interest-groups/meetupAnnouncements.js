const positive = (value) => Number.isSafeInteger(value) && value > 0;

export function parseGroupPostTarget(hash) {
  const params = new URLSearchParams(hash.split("?")[1] || "");
  if (!params.has("post_id")) return { postId: null, invalid: false };
  const values = params.getAll("post_id");
  const value = values[0];
  const id = Number(value);
  return values.length === 1 && /^[1-9][0-9]*$/.test(value) && positive(id)
    ? { postId: id, invalid: false }
    : { postId: null, invalid: true };
}

export function validMeetupAnnouncement(value, post) {
  if (value == null) return true; // Ordinary/legacy posts have no association.
  return (
    positive(value.post_id) &&
    positive(value.group_id) &&
    value.post_id === post.post_id &&
    value.group_id === post.group_id &&
    positive(value.source_slot_id) &&
    ((value.title === undefined &&
      value.location === undefined &&
      value.starts_at === undefined &&
      value.ends_at === undefined) ||
      (typeof value.title === "string" &&
        typeof value.location === "string" &&
        ((value.state === "cancelled" &&
          value.starts_at === null &&
          value.ends_at === null) ||
          (typeof value.starts_at === "string" &&
            typeof value.ends_at === "string" &&
            Number.isFinite(Date.parse(value.starts_at)) &&
            Date.parse(value.ends_at) > Date.parse(value.starts_at))))) &&
    ((value.state === "published" && positive(value.meetup_id)) ||
      (value.state === "cancelled" && value.meetup_id === null)) &&
    value.link ===
      `#/interest-group?group_id=${post.group_id}&post_id=${post.post_id}`
  );
}

export function groupPostTargetStatus(
  target,
  { loading, error, group, posts },
) {
  if (target.invalid) return "invalid";
  if (target.postId === null) return "none";
  if (loading) return "loading";
  if (error) return "error";
  // Even Public meetup announcements require current membership.
  if (!group?.is_member) return "unavailable";
  return posts.some((post) => post.post_id === target.postId)
    ? "ready"
    : "unavailable";
}
