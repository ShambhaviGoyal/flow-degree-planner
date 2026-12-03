import { AttendanceProvider } from "./MeetupAttendance.jsx";
import { sortPostsNewest } from "./postInteractions.js";
import PostComposer from "./PostComposer.jsx";
import {
  parseGroupPostTarget,
  validMeetupAnnouncement,
  groupPostTargetStatus,
} from "./meetupAnnouncements.js";
import React, { useEffect, useRef, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
import {
  createPostInteractions,
  commentDraftStorage,
  validInteractionSummary,
  reconcilePostRefresh,
} from "./postInteractions.js";
import InterestGroupPost from "./InterestGroupPost.jsx";
import GroupEvents from "./GroupEvents.jsx";
import MembershipRequests from "./MembershipRequests.jsx";
import GroupManagement from "./GroupManagement.jsx";
import {
  clearGroupCommentDrafts,
  reconcileGroupMetadata,
} from "./groupManagement.js";

import {
  canJoinGroup,
  admissionAction,
  confirmedAdmission,
  canViewGroupContent,
  validGroupVisibility,
  privateAdmissionMessage,
} from "./groupVisibility.js";

export function PrivateGroupAccess({ group, pending, onAdmission }) {
  return (
    <section className="card interest-groups-message" role="status">
      <p>{privateAdmissionMessage}</p>
      {group?.admission_state === "pending" ? (
        <p role="status">Pending admin approval</p>
      ) : (
        admissionAction(group) === "request" && (
          <button
            type="button"
            className="interest-group-primary"
            disabled={pending}
            onClick={onAdmission}
          >
            {pending ? "Submitting..." : "Request to Join"}
          </button>
        )
      )}
    </section>
  );
}

const groupsEndpoint = "controllers/interest-groups/groups.php";
const postsEndpoint = "controllers/interest-groups/posts.php";
const membershipsEndpoint = "controllers/interest-groups/memberships.php";
const membersEndpoint = "controllers/interest-groups/members.php";
const memberRolesEndpoint = "controllers/interest-groups/member-roles.php";

export function parseInterestGroupRouteId(hash) {
  const value = new URLSearchParams(hash.split("?")[1] || "").get("group_id");
  if (!value || !/^[1-9][0-9]*$/.test(value)) return null;
  const id = Number(value);
  return Number.isInteger(id) && id <= 2147483647 ? id : null;
}

export function validateInterestGroupPostBody(value) {
  const body = value.trim();
  if (!body) return { body, error: "Write a post before submitting." };
  if ([...body].length > 2000) {
    return { body, error: "Posts must be 2000 characters or fewer." };
  }
  return { body, error: "" };
}

function isAccessError(error) {
  return (
    error.status === 401 ||
    (error.status === 403 && error.message === "Student access required.")
  );
}

function isCsrfError(error) {
  return (
    error.status === 403 &&
    error.message === "Reload groups before making changes."
  );
}

function postDate(value) {
  const parsed = new Date(value.replace(" ", "T"));
  return Number.isNaN(parsed.getTime())
    ? value
    : parsed.toLocaleString(undefined, {
        dateStyle: "medium",
        timeStyle: "short",
      });
}

function memberInitials(name) {
  const parts = name.trim().split(/\s+/);
  return [parts[0], parts.length > 1 ? parts.at(-1) : ""]
    .filter(Boolean)
    .map((part) => [...part][0].toLocaleUpperCase())
    .join("");
}

export function canChangeMemberRole(
  member,
  isAdmin,
  adminCount,
  currentStudentId,
) {
  return Boolean(
    isAdmin &&
    Number.isInteger(currentStudentId) &&
    currentStudentId > 0 &&
    member.student_id !== currentStudentId &&
    (member.role === "member" || adminCount > 1),
  );
}

export async function saveInterestGroupMemberRole(
  groupId,
  studentId,
  role,
  csrfToken,
) {
  const result = await requestApi(memberRolesEndpoint, {
    method: "POST",
    json: { group_id: groupId, student_id: studentId, role },
    headers: { "X-CSRF-Token": csrfToken },
  });
  if (
    result.member?.student_id !== studentId ||
    result.member.role !== role ||
    typeof result.member.full_name !== "string"
  ) {
    throw new Error("The updated member response is incomplete.");
  }
  return result.member;
}

export function RoleConfirmationDialog({
  member,
  pending,
  onCancel,
  onConfirm,
  dialogRef,
  confirmRef,
}) {
  const promoting = member.role === "member";
  return (
    <div className="interest-group-dialog-backdrop">
      <div
        ref={dialogRef}
        className="interest-group-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="group-role-dialog-title"
        aria-describedby="group-role-dialog-description"
      >
        <h2 id="group-role-dialog-title">
          {promoting ? "Make group admin?" : "Remove group admin?"}
        </h2>
        <p id="group-role-dialog-description">
          {promoting
            ? `${member.full_name} will be able to manage member roles in this group.`
            : `${member.full_name} will no longer be able to manage member roles in this group.`}
        </p>
        <div className="interest-group-dialog-actions">
          <button
            type="button"
            className="interest-group-secondary"
            onClick={onCancel}
            disabled={pending}
          >
            Cancel
          </button>
          <button
            ref={confirmRef}
            type="button"
            className="interest-group-primary"
            onClick={onConfirm}
            disabled={pending}
          >
            {pending
              ? "Updating..."
              : promoting
                ? "Make Admin"
                : "Remove Admin"}
          </button>
        </div>
      </div>
    </div>
  );
}

export function MembersDirectory({
  members,
  loading,
  error,
  onRetry,
  isAdmin = false,
  currentStudentId = null,
  onRoleChange,
  updatingStudentId = null,
  roleError = "",
  roleNotice = "",
  hidden = false,
  children,
}) {
  const adminCount =
    members?.filter((member) => member.role === "admin").length || 0;
  return (
    <section
      id="group-members-panel"
      className="interest-group-members-panel"
      role="tabpanel"
      aria-labelledby="group-members-tab"
      tabIndex={0}
      hidden={hidden}
    >
      <div className="interest-group-members-heading">
        <h2>Members</h2>
        {members && (
          <p aria-live="polite">
            {members.length} {members.length === 1 ? "member" : "members"}
          </p>
        )}
      </div>
      {roleNotice && (
        <p className="interest-groups-notice" role="status">
          {roleNotice}
        </p>
      )}
      {roleError && (
        <p
          className="interest-group-action-error interest-group-role-error"
          role="alert"
        >
          {roleError}
        </p>
      )}
      {loading && !members ? (
        <div className="card interest-groups-message" role="status">
          Loading members...
        </div>
      ) : error ? (
        <div className="card interest-groups-message" role="alert">
          <p>{error}</p>
          <button
            type="button"
            className="interest-group-secondary"
            onClick={onRetry}
          >
            Try again
          </button>
        </div>
      ) : members?.length === 0 ? (
        <div className="card interest-groups-message" role="status">
          No members to show yet.
        </div>
      ) : members ? (
        <ul className="interest-group-member-list">
          {members.map((member) => (
            <li className="card interest-group-member" key={member.student_id}>
              <span className="interest-group-member-avatar" aria-hidden="true">
                {memberInitials(member.full_name)}
              </span>
              <span className="interest-group-member-name">
                {member.full_name}
              </span>
              <div className="interest-group-member-actions">
                <span
                  className={`interest-group-member-badge${member.role === "admin" ? " interest-group-member-badge-admin" : ""}`}
                >
                  {member.role === "admin" ? "Admin" : "Member"}
                </span>
                {canChangeMemberRole(
                  member,
                  isAdmin,
                  adminCount,
                  currentStudentId,
                ) && (
                  <button
                    type="button"
                    className="interest-group-secondary interest-group-role-button"
                    onClick={(event) =>
                      onRoleChange(member, event.currentTarget)
                    }
                    disabled={updatingStudentId !== null}
                    aria-label={`${member.role === "admin" ? "Remove Admin from" : "Make Admin for"} ${member.full_name}`}
                  >
                    {updatingStudentId === member.student_id
                      ? "Updating..."
                      : member.role === "admin"
                        ? "Remove Admin"
                        : "Make Admin"}
                  </button>
                )}
              </div>
            </li>
          ))}
        </ul>
      ) : null}
      {children}
    </section>
  );
}

export default function StudentInterestGroup() {
  const groupId = parseInterestGroupRouteId(window.location.hash);
  const postTarget = parseGroupPostTarget(window.location.hash);
  const focusedPost = useRef(null);
  const [highlightedPost, setHighlightedPost] = useState(null);
  const [postsReload, setPostsReload] = useState(0);
  const [group, setGroup] = useState(null);
  const deletedGroups = useRef(new Set());
  const metadataRevision = useRef(0);
  const knownGroupPosts = useRef(new Map());
  const [csrfToken, setCsrfToken] = useState("");
  const [posts, setPosts] = useState([]);
  const interactionStores = useRef(new Map());
  const postVersions = useRef(new Map());
  const deletedPosts = useRef(new Set());
  const csrfRef = useRef(csrfToken);
  csrfRef.current = csrfToken;
  const interactionsFor = (post) => {
    const cached = interactionStores.current.get(post.post_id);
    if (cached && cached.viewerId !== group.current_student_id) {
      cached.dispose();
      interactionStores.current.delete(post.post_id);
    }
    if (!interactionStores.current.has(post.post_id))
      interactionStores.current.set(
        post.post_id,
        createPostInteractions(
          post,
          () => csrfRef.current,
          undefined,
          undefined,
          commentDraftStorage(
            group.current_student_id,
            post.post_id,
            post.group_id,
          ),
          (error) => {
            metadataRevision.current++;
            setMembershipError(error.message);
            setPosts([]);
            setMembers(null);
            setGroup((current) =>
              current?.group_id === post.group_id
                ? {
                    ...current,
                    can_view_content: false,
                    is_member: false,
                    is_admin: false,
                  }
                : current,
            );
            setReload((value) => value + 1);
          },
        ),
      );
    return interactionStores.current.get(post.post_id);
  };
  const [activeTab, setActiveTab] = useState("posts");
  const [members, setMembers] = useState(null);
  const [membersLoading, setMembersLoading] = useState(false);
  const [membersError, setMembersError] = useState("");
  const [membersReload, setMembersReload] = useState(0);
  const [roleTarget, setRoleTarget] = useState(null);
  const [rolePending, setRolePending] = useState(false);
  const [roleError, setRoleError] = useState("");
  const [roleNotice, setRoleNotice] = useState("");
  const [groupLoading, setGroupLoading] = useState(Boolean(groupId));
  const [postsLoading, setPostsLoading] = useState(Boolean(groupId));
  const [groupError, setGroupError] = useState("");
  const [postsError, setPostsError] = useState("");
  const [accessError, setAccessError] = useState("");
  const [membershipError, setMembershipError] = useState("");
  const [notice, setNotice] = useState("");
  const [joining, setJoining] = useState(false);
  const [reload, setReload] = useState(0);
  const joiningRef = useRef(false);
  const rolePendingRef = useRef(false);
  const roleTriggerRef = useRef(null);
  const roleDialogRef = useRef(null);
  const roleConfirmRef = useRef(null);
  const postsTabRef = useRef(null);
  const postsTitleRef = useRef(null);
  const membersTabRef = useRef(null);
  const eventsTabRef = useRef(null);

  useEffect(() => {
    setActiveTab("posts");
    setMembers(null);
    setMembersError("");
    setRoleTarget(null);
    setRoleError("");
    setRoleNotice("");
  }, [groupId]);

  useEffect(() => {
    // Revalidate access on the next visit instead of retaining private data.
    if (activeTab !== "members") setMembers(null);
  }, [activeTab]);

  useEffect(() => {
    if (groupId === null) return;
    const controller = new AbortController();
    const groupRevision = metadataRevision.current;
    setGroup((current) => (current?.group_id === groupId ? current : null));
    setGroupLoading(true);
    setPosts((current) => current.filter((post) => post.group_id === groupId));
    setPostsLoading(true);
    setGroupError("");
    setPostsError("");
    setCsrfToken("");
    requestApi(`${groupsEndpoint}?group_id=${groupId}`, {
      signal: controller.signal,
    })
      .then((data) => {
        if (controller.signal.aborted || deletedGroups.current.has(groupId))
          return;
        if (
          data.group?.group_id !== groupId ||
          !Number.isInteger(data.group.version) ||
          data.group.version < 1 ||
          typeof data.group.group_name !== "string" ||
          typeof data.group.interest_name !== "string" ||
          !validGroupVisibility(data.group.visibility) ||
          typeof data.group.is_member !== "boolean" ||
          typeof data.group.is_admin !== "boolean" ||
          !Number.isInteger(data.group.current_student_id) ||
          data.group.current_student_id < 1 ||
          !(
            Number.isInteger(data.group.member_count) ||
            (data.group.visibility === "Private" &&
              !data.group.is_member &&
              data.group.member_count === null)
          ) ||
          typeof data.csrfToken !== "string"
        ) {
          throw new Error("The group response is incomplete.");
        }
        if (groupRevision !== metadataRevision.current) return;
        if (groupRevision === metadataRevision.current)
          setGroup((current) => reconcileGroupMetadata(current, data.group));
        setCsrfToken(data.csrfToken);
        if (!data.group.is_member) {
          setPosts((current) =>
            current.filter((post) => post.meetup_announcement == null),
          );
        }
        if (!canViewGroupContent(data.group)) {
          setPosts([]);
          setPostsLoading(false);
          for (const store of interactionStores.current.values())
            if (store.groupId === groupId) store.revokeMembership();
        }
      })
      .catch((error) => {
        if (controller.signal.aborted || error.name === "AbortError") return;
        if (
          deletedGroups.current.has(groupId) ||
          groupRevision !== metadataRevision.current
        )
          return;
        if (isAccessError(error)) setAccessError(error.message);
        setGroupError(error.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setGroupLoading(false);
      });
    return () => controller.abort();
  }, [groupId, reload]);

  useEffect(() => {
    if (group?.group_id !== groupId || groupLoading) return;
    if (!canViewGroupContent(group)) {
      setPosts([]);
      setPostsLoading(false);
      return;
    }
    const controller = new AbortController();
    const versionSnapshot = new Map(postVersions.current);
    const interactionSnapshot = new Map(
      [...interactionStores.current].map(([id, store]) => [
        id,
        store.getRevision(),
      ]),
    );
    setPostsLoading(true);
    setPostsError("");
    requestApi(`${postsEndpoint}?group_id=${groupId}`, {
      signal: controller.signal,
    })
      .then((data) => {
        if (controller.signal.aborted || deletedGroups.current.has(groupId))
          return;
        if (
          !Array.isArray(data.posts) ||
          data.posts.some(
            (post) =>
              post.group_id !== groupId ||
              !Number.isInteger(post.post_id) ||
              typeof post.body !== "string" ||
              typeof post.author_name !== "string" ||
              typeof post.created_at !== "string" ||
              !validInteractionSummary(post) ||
              !validMeetupAnnouncement(post.meetup_announcement, post),
          )
        ) {
          throw new Error("The posts response is incomplete.");
        }
        for (const post of data.posts) {
          if (!knownGroupPosts.current.has(groupId))
            knownGroupPosts.current.set(groupId, new Set());
          knownGroupPosts.current.get(groupId).add(post.post_id);
          if (deletedPosts.current.has(post.post_id)) continue;
          const store = interactionStores.current.get(post.post_id);
          if (store)
            store.acceptPost(post, interactionSnapshot.get(post.post_id));
        }
        setPosts((current) => {
          const changed = new Set(
            [...postVersions.current]
              .filter(([id, version]) => version !== versionSnapshot.get(id))
              .map(([id]) => id),
          );
          const next = reconcilePostRefresh(
            current.filter((item) => item.group_id === groupId),
            data.posts,
            changed,
            deletedPosts.current,
          );
          const retained = new Set(next.map((post) => post.post_id));
          for (const post of current)
            if (post.group_id === groupId && !retained.has(post.post_id)) {
              interactionStores.current.get(post.post_id)?.dispose();
              interactionStores.current.delete(post.post_id);
            }
          return next;
        });
      })
      .catch((error) => {
        if (controller.signal.aborted || error.name === "AbortError") return;
        if (isAccessError(error)) setAccessError(error.message);
        setPostsError(error.message);
        // Never retain previously visible bodies after a content-access denial.
        if (
          error.status === 403 &&
          !isCsrfError(error) &&
          !isAccessError(error)
        ) {
          setPosts([]);
          setGroup((current) =>
            current?.group_id === groupId
              ? { ...current, can_view_content: false }
              : current,
          );
          for (const store of interactionStores.current.values())
            if (store.groupId === groupId) store.revokeMembership();
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setPostsLoading(false);
      });

    return () => controller.abort();
  }, [
    groupId,
    groupLoading,
    group?.current_student_id,
    group?.is_member,
    group?.can_view_content,
    reload,
    postsReload,
  ]);

  const targetStatus = groupPostTargetStatus(postTarget, {
    loading: groupLoading || postsLoading,
    error: groupError || postsError || accessError,
    group,
    posts,
  });
  useEffect(() => {
    if (postTarget.postId !== null || postTarget.invalid) setActiveTab("posts");
  }, [postTarget.postId, postTarget.invalid]);
  useEffect(() => {
    if (targetStatus !== "ready" || activeTab !== "posts") return;
    const key = `${groupId}:${postTarget.postId}`;
    if (focusedPost.current === key) return;
    const node = document.getElementById(`group-post-${postTarget.postId}`);
    if (!node) return;
    focusedPost.current = key;
    node.focus({ preventScroll: true });
    node.scrollIntoView({ block: "start", behavior: "instant" });
    setHighlightedPost(postTarget.postId);
  }, [targetStatus, activeTab, groupId, postTarget.postId, posts]);
  useEffect(() => {
    if (highlightedPost === null) return;
    const timer = setTimeout(() => setHighlightedPost(null), 3000);
    return () => clearTimeout(timer);
  }, [highlightedPost]);

  useEffect(() => {
    if (group?.group_id !== groupId || group.is_member) return;
    for (const store of interactionStores.current.values())
      if (store.groupId === groupId) store.revokeMembership();
    setMembers(null);
    setMembersError("");
    setRoleTarget(null);
    if (activeTab !== "posts") setActiveTab("posts");
  }, [group, groupId, activeTab]);

  useEffect(() => {
    if (!roleTarget) return;
    const oldOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    roleConfirmRef.current?.focus();
    const onKeyDown = (event) => {
      if (event.key === "Escape") {
        event.preventDefault();
        if (!rolePendingRef.current) closeRoleDialog();
      } else if (event.key === "Tab") {
        const focusable = [
          ...roleDialogRef.current.querySelectorAll("button:not([disabled])"),
        ];
        const first = focusable[0];
        const last = focusable.at(-1);
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    };
    document.addEventListener("keydown", onKeyDown);
    return () => {
      document.body.style.overflow = oldOverflow;
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [roleTarget]);

  useEffect(() => {
    if (
      activeTab !== "members" ||
      !group?.is_member ||
      group.group_id !== groupId ||
      (members?.groupId === groupId && members.reload === membersReload)
    )
      return;
    const controller = new AbortController();
    setMembersLoading(true);
    setMembersError("");
    requestApi(`${membersEndpoint}?group_id=${groupId}`, {
      signal: controller.signal,
    })
      .then((data) => {
        if (controller.signal.aborted || deletedGroups.current.has(groupId))
          return;
        if (
          !Array.isArray(data?.members) ||
          data.members.some(
            (member) =>
              !member ||
              !Number.isInteger(member.student_id) ||
              member.student_id < 1 ||
              typeof member.full_name !== "string" ||
              !member.full_name.trim() ||
              !["member", "admin"].includes(member.role),
          )
        ) {
          throw new Error("The members response is incomplete.");
        }
        setMembers({ groupId, reload: membersReload, list: data.members });
      })
      .catch((error) => {
        if (controller.signal.aborted || error.name === "AbortError") return;
        if (isAccessError(error)) setAccessError(error.message);
        if (error.status === 403 && !isAccessError(error)) {
          setGroup((current) =>
            current?.group_id === groupId
              ? { ...current, is_member: false }
              : current,
          );
          setMembers(null);
          setActiveTab("posts");
          setMembershipError(error.message);
          postsTabRef.current?.focus();
        } else {
          setMembersError(error.message);
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setMembersLoading(false);
      });
    return () => controller.abort();
  }, [activeTab, group?.group_id, group?.is_member, groupId, membersReload]);

  function activateTab(tab) {
    if (tab === "posts" && activeTab !== "posts")
      setPostsReload((value) => value + 1);
    if (tab === "members" && activeTab !== "members") {
      // Recheck current visibility and role before mounting privileged review.
      setGroupLoading(true);
      setReload((value) => value + 1);
    }
    setActiveTab(tab);
  }

  function handleTabKeyDown(event) {
    if (!["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) return;
    event.preventDefault();
    const tabs = group.is_member ? ["posts", "members", "events"] : ["posts"];
    const index = tabs.indexOf(activeTab);
    const next =
      event.key === "Home"
        ? tabs[0]
        : event.key === "End"
          ? tabs.at(-1)
          : tabs[
              (index + (event.key === "ArrowRight" ? 1 : tabs.length - 1)) %
                tabs.length
            ];
    activateTab(next);
    ({ posts: postsTabRef, members: membersTabRef, events: eventsTabRef })[
      next
    ].current?.focus();
  }

  function closeRoleDialog() {
    if (rolePendingRef.current) return;
    const trigger = roleTriggerRef.current;
    setRoleTarget(null);
    requestAnimationFrame(() => {
      (trigger?.isConnected ? trigger : membersTabRef.current)?.focus();
    });
  }

  function confirmRoleChange(member, trigger) {
    if (!group?.is_admin || !csrfToken || rolePendingRef.current) return;
    const current = members?.list.find(
      (item) => item.student_id === member.student_id,
    );
    const adminCount =
      members?.list.filter((item) => item.role === "admin").length || 0;
    if (
      !current ||
      !canChangeMemberRole(current, true, adminCount, group.current_student_id)
    )
      return;
    roleTriggerRef.current = trigger;
    setRoleError("");
    setRoleNotice("");
    setRoleTarget(current);
  }

  async function updateMemberRole() {
    if (rolePendingRef.current || !roleTarget || !group?.is_admin || !csrfToken)
      return;
    const target = roleTarget;
    const role = target.role === "member" ? "admin" : "member";
    rolePendingRef.current = true;
    setRolePending(true);
    setRoleError("");
    try {
      const savedMember = await saveInterestGroupMemberRole(
        groupId,
        target.student_id,
        role,
        csrfToken,
      );
      setMembers((current) => {
        if (current?.groupId !== groupId) return current;
        const list = current.list.map((member) =>
          member.student_id === target.student_id ? savedMember : member,
        );
        list.sort(
          (a, b) =>
            Number(b.role === "admin") - Number(a.role === "admin") ||
            a.full_name.localeCompare(b.full_name) ||
            a.student_id - b.student_id,
        );
        return { ...current, list };
      });
      setRoleNotice(
        `${savedMember.full_name} is now ${role === "admin" ? "an admin" : "a member"}.`,
      );
      setMembersReload((value) => value + 1);
      setReload((value) => value + 1);
    } catch (error) {
      if (isAccessError(error)) setAccessError(error.message);
      if (isCsrfError(error)) setReload((value) => value + 1);
      if (
        error.status === 403 &&
        !isAccessError(error) &&
        !isCsrfError(error)
      ) {
        setGroup((current) =>
          current?.group_id === groupId
            ? { ...current, is_admin: false }
            : current,
        );
        setReload((value) => value + 1);
      }
      if (error.status === 404 || error.status === 409) {
        setMembersReload((value) => value + 1);
        setReload((value) => value + 1);
      }
      setRoleError(
        isCsrfError(error)
          ? "Your session token is reloading. Please try again shortly."
          : error.status === 401
            ? "Your session has ended. Log in again to manage members."
            : error.status === 403
              ? "You no longer have permission to manage group members."
              : error.status === 404
                ? "This group or member is no longer available. The directory is refreshing."
                : error.status === 409
                  ? `${error.message} The directory is refreshing.`
                  : error.message,
      );
    } finally {
      rolePendingRef.current = false;
      setRolePending(false);
      closeRoleDialog();
    }
  }

  async function joinGroup() {
    if (joiningRef.current || !admissionAction(group) || !csrfToken) return;
    joiningRef.current = true;
    setJoining(true);
    setMembershipError("");
    setNotice("");
    try {
      const result = await requestApi(membershipsEndpoint, {
        method: "POST",
        json: { action: admissionAction(group), group_id: groupId },
        headers: { "X-CSRF-Token": csrfToken },
      });
      const saved = confirmedAdmission(result, groupId, admissionAction(group));
      setGroup(saved);
      setNotice(
        saved.admission_state === "pending"
          ? "Membership request saved. Pending admin approval."
          : "You joined this group. You can now write a post.",
      );
      setReload((value) => value + 1);
    } catch (error) {
      if (isAccessError(error)) setAccessError(error.message);
      setReload((value) => value + 1);
      setMembershipError(
        isCsrfError(error)
          ? "Your session token is reloading. Please try again shortly."
          : error.message,
      );
    } finally {
      joiningRef.current = false;
      setJoining(false);
    }
  }

  function postCreated(post) {
    postVersions.current.set(
      post.post_id,
      (postVersions.current.get(post.post_id) || 0) + 1,
    );
    setPosts((current) =>
      current.some((item) => item.post_id === post.post_id)
        ? current
        : sortPostsNewest([...current, post]),
    );
    setPostsError("");
    setNotice("Your post was published.");
  }
  function postCreationFailed(error) {
    if (isAccessError(error)) setAccessError(error.message);
    if (isCsrfError(error)) setReload((value) => value + 1);
    if (error.status === 403 && !isAccessError(error) && !isCsrfError(error)) {
      setGroup((current) => ({ ...current, is_member: false }));
      setMembershipError(error.message);
    }
  }

  return (
    <AttendanceProvider
      key={`${groupId}:${group?.current_student_id}:${Boolean(group?.is_member)}`}
      groupId={groupId}
      enabled={Boolean(group?.is_member)}
      csrfToken={csrfToken}
    >
      <StudentHeader active="interest-groups" />
      <main
        id="main-content"
        tabIndex={-1}
        className="interest-group-detail-page"
      >
        <a className="interest-group-back" href="#/interest-groups">
          ← Back to Interest Groups
        </a>

        {groupId === null ? (
          <section className="card interest-groups-message" role="alert">
            <h1>Invalid group link</h1>
            <p>Choose a group from the Interest Groups page.</p>
          </section>
        ) : accessError ? (
          <section className="card interest-groups-message" role="alert">
            <h1>Student access required</h1>
            <p>{accessError}</p>
            <a href="#/login">Log in with a student account</a>
          </section>
        ) : groupLoading && !group ? (
          <section className="card interest-groups-message" role="status">
            Loading group...
          </section>
        ) : groupError ? (
          <section className="card interest-groups-message" role="alert">
            <h1>
              {groupError === "Group not found."
                ? "Group not found"
                : "Unable to load group"}
            </h1>
            <p>{groupError}</p>
            {groupError !== "Group not found." && (
              <button
                type="button"
                className="interest-group-secondary"
                onClick={() => setReload((value) => value + 1)}
              >
                Try again
              </button>
            )}
          </section>
        ) : group?.group_id === groupId ? (
          <>
            <header className="card interest-group-detail-hero">
              <p className="interest-groups-eyebrow">Student community</p>
              <h1>{group.group_name}</h1>
              <p className="interest-group-visibility">{group.visibility}</p>
              <div className="interest-group-detail-meta">
                <span className="interest-group-topic">
                  {group.interest_name}
                </span>
                {!groupLoading &&
                  canViewGroupContent(group) &&
                  Number.isInteger(group.member_count) && (
                    <span>
                      {group.member_count}{" "}
                      {group.member_count === 1 ? "member" : "members"}
                    </span>
                  )}
                <span
                  className={group.is_member ? "interest-group-joined" : ""}
                >
                  {group.is_member ? "Joined" : "Not a member"}
                </span>
              </div>
              <GroupManagement
                key={group.group_id}
                group={group}
                csrfToken={csrfToken}
                onSaved={(saved, token) => {
                  if (deletedGroups.current.has(groupId)) return;
                  metadataRevision.current++;
                  setGroup((current) => reconcileGroupMetadata(current, saved));
                  if (token !== undefined) setCsrfToken(token);
                }}
                onUnavailable={() => {
                  deletedGroups.current.add(groupId);
                  setGroup(null);
                  setGroupError("Group not found.");
                }}
                onDeleted={() => {
                  deletedGroups.current.add(groupId);
                  metadataRevision.current++;
                  const ids = new Set(
                    knownGroupPosts.current.get(groupId) || [],
                  );
                  for (const post of posts)
                    if (post.group_id === groupId) ids.add(post.post_id);
                  for (const [id, store] of interactionStores.current) {
                    if (
                      store.groupId === groupId &&
                      store.viewerId === group.current_student_id
                    ) {
                      ids.add(id);
                      store.dispose();
                      interactionStores.current.delete(id);
                    }
                  }
                  clearGroupCommentDrafts(
                    group.current_student_id,
                    groupId,
                    ids,
                  );
                  setGroup(null);
                  setPosts([]);
                  setMembers(null);
                  setRoleTarget(null);
                  setGroupError("Group not found.");
                  window.location.hash = "/interest-groups";
                }}
              />
              {canJoinGroup(group) && (
                <div className="interest-group-detail-join">
                  <p>
                    Join this group to write posts, view its members, and plan
                    meetups. You can read the conversation now.
                  </p>
                  <button
                    type="button"
                    className="interest-group-primary"
                    disabled={joining || !csrfToken}
                    onClick={joinGroup}
                  >
                    {joining ? "Joining..." : "Join Group"}
                  </button>
                </div>
              )}
              {membershipError && (
                <p className="interest-group-action-error" role="alert">
                  {membershipError}
                </p>
              )}
            </header>

            {notice && (
              <p className="interest-groups-notice" role="status">
                {notice}
              </p>
            )}

            {groupLoading ? (
              <section className="card interest-groups-message" role="status">
                Checking group access...
              </section>
            ) : !canViewGroupContent(group) ? (
              <PrivateGroupAccess
                group={group}
                pending={joining || !csrfToken}
                onAdmission={joinGroup}
              />
            ) : (
              <>
                <div
                  className="interest-group-tabs"
                  role="tablist"
                  aria-label="Group sections"
                  onKeyDown={handleTabKeyDown}
                >
                  <button
                    id="group-posts-tab"
                    ref={postsTabRef}
                    type="button"
                    role="tab"
                    aria-selected={activeTab === "posts"}
                    aria-controls="group-posts-panel"
                    tabIndex={activeTab === "posts" ? 0 : -1}
                    onClick={() => activateTab("posts")}
                  >
                    Posts
                  </button>
                  <button
                    id="group-members-tab"
                    ref={membersTabRef}
                    type="button"
                    role="tab"
                    aria-selected={activeTab === "members"}
                    aria-controls="group-members-panel"
                    tabIndex={activeTab === "members" ? 0 : -1}
                    disabled={!group.is_member}
                    onClick={() => activateTab("members")}
                  >
                    Members
                  </button>
                  <button
                    id="group-events-tab"
                    ref={eventsTabRef}
                    type="button"
                    role="tab"
                    aria-selected={activeTab === "events"}
                    aria-controls="group-events-panel"
                    tabIndex={activeTab === "events" ? 0 : -1}
                    disabled={!group.is_member}
                    onClick={() => setActiveTab("events")}
                  >
                    Events
                  </button>
                </div>

                <div
                  id="group-posts-panel"
                  className="interest-group-detail-layout"
                  role="tabpanel"
                  aria-labelledby="group-posts-tab"
                  tabIndex={0}
                  hidden={activeTab !== "posts"}
                >
                  <section
                    className="interest-group-posts"
                    aria-labelledby="group-posts-title"
                  >
                    <h2
                      id="group-posts-title"
                      ref={postsTitleRef}
                      tabIndex={-1}
                    >
                      Posts
                    </h2>
                    {targetStatus === "invalid" && (
                      <p className="card interest-groups-message" role="alert">
                        Invalid post link. Choose a post from this group
                        instead.
                      </p>
                    )}
                    {targetStatus === "unavailable" && (
                      <p className="card interest-groups-message" role="status">
                        This announcement is unavailable. It may have been
                        removed, or you may no longer have access to it.
                      </p>
                    )}
                    {postsError && (
                      <div
                        className="card interest-groups-message"
                        role="alert"
                      >
                        <p>{postsError}</p>
                        <button
                          type="button"
                          className="interest-group-secondary"
                          onClick={() => setReload((value) => value + 1)}
                        >
                          Try again
                        </button>
                      </div>
                    )}
                    {postsLoading && posts.length === 0 ? (
                      <div
                        className="card interest-groups-message"
                        role="status"
                      >
                        Loading posts...
                      </div>
                    ) : postsError &&
                      posts.length === 0 ? null : posts.length === 0 ? (
                      <div
                        className="card interest-groups-message"
                        role="status"
                      >
                        No posts yet. Be the first to start a conversation!
                      </div>
                    ) : (
                      <div className="interest-group-post-list">
                        {posts.map((post) => (
                          <InterestGroupPost
                            key={post.post_id}
                            post={post}
                            targeted={highlightedPost === post.post_id}
                            interactions={interactionsFor(post)}
                            csrfToken={csrfToken}
                            validate={validateInterestGroupPostBody}
                            formatDate={postDate}
                            onRefresh={() => setReload((value) => value + 1)}
                            onSaved={(saved) => {
                              postVersions.current.set(
                                saved.post_id,
                                (postVersions.current.get(saved.post_id) || 0) +
                                  1,
                              );
                              setPosts((current) =>
                                current.map((item) =>
                                  item.post_id === saved.post_id &&
                                  item.group_id === saved.group_id
                                    ? saved
                                    : item,
                                ),
                              );
                            }}
                            onDeleted={(deleted) => {
                              deletedPosts.current.add(deleted.post_id);
                              postVersions.current.set(
                                deleted.post_id,
                                (postVersions.current.get(deleted.post_id) ||
                                  0) + 1,
                              );
                              interactionStores.current
                                .get(deleted.post_id)
                                ?.dispose();
                              setPosts((current) =>
                                current.filter(
                                  (item) =>
                                    item.post_id !== deleted.post_id ||
                                    item.group_id !== deleted.group_id,
                                ),
                              );
                              postsTitleRef.current?.focus();
                            }}
                          />
                        ))}
                      </div>
                    )}
                  </section>

                  {group.is_member ? (
                    <PostComposer
                      key={`${groupId}:${group.current_student_id}`}
                      groupId={groupId}
                      csrfToken={csrfToken}
                      loading={postsLoading}
                      validate={validateInterestGroupPostBody}
                      onCreated={postCreated}
                      onFailure={postCreationFailed}
                      onStart={() => setNotice("")}
                    />
                  ) : (
                    <aside className="card interest-group-composer">
                      <h2>Want to post?</h2>
                      <p>Join this group to take part in the conversation.</p>
                    </aside>
                  )}
                </div>
                {group.is_member && (
                  <MembersDirectory
                    members={members?.groupId === groupId ? members.list : null}
                    loading={membersLoading || (!members && !membersError)}
                    error={membersError}
                    isAdmin={
                      group.is_admin && !groupLoading && Boolean(csrfToken)
                    }
                    currentStudentId={group.current_student_id}
                    onRoleChange={confirmRoleChange}
                    updatingStudentId={
                      rolePending ? roleTarget?.student_id : null
                    }
                    roleError={roleError}
                    roleNotice={roleNotice}
                    onRetry={() => {
                      setMembers(null);
                      setMembersReload((value) => value + 1);
                    }}
                    hidden={activeTab !== "members"}
                  >
                    {activeTab === "members" &&
                      group.visibility === "Private" &&
                      group.is_admin &&
                      group.is_member && (
                        <MembershipRequests
                          group={group}
                          csrfToken={csrfToken}
                          onApproved={() => {
                            setMembersReload((v) => v + 1);
                            setReload((v) => v + 1);
                          }}
                          onDenied={() => {
                            setMembershipError(
                              "Group admin access was lost or applicant review is unavailable. Group details have been refreshed.",
                            );
                            setGroup((current) =>
                              current
                                ? { ...current, is_admin: false }
                                : current,
                            );
                            setReload((v) => v + 1);
                          }}
                        />
                      )}
                  </MembersDirectory>
                )}
                {group.is_member && activeTab === "events" && (
                  <GroupEvents
                    key={groupId}
                    groupId={groupId}
                    isAdmin={
                      group.is_admin && !groupLoading && Boolean(csrfToken)
                    }
                    csrfToken={csrfToken}
                    onAccessError={setAccessError}
                    onRefreshGroup={() => setReload((value) => value + 1)}
                    onMeetupChanged={() => setPostsReload((value) => value + 1)}
                  />
                )}
                {group.is_member && activeTab !== "events" && (
                  <section
                    id="group-events-panel"
                    role="tabpanel"
                    aria-labelledby="group-events-tab"
                    hidden
                  />
                )}
              </>
            )}
            {roleTarget && (
              <RoleConfirmationDialog
                member={roleTarget}
                pending={rolePending}
                onCancel={closeRoleDialog}
                onConfirm={updateMemberRole}
                dialogRef={roleDialogRef}
                confirmRef={roleConfirmRef}
              />
            )}
          </>
        ) : null}
      </main>
    </AttendanceProvider>
  );
}
