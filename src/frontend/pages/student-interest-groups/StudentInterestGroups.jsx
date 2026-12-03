import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";

import {
  canJoinGroup,
  admissionAction,
  confirmedAdmission,
  validGroupVisibility,
  privateAdmissionMessage,
} from "./groupVisibility.js";

const groupsEndpoint = "controllers/interest-groups/groups.php";
const membershipsEndpoint = "controllers/interest-groups/memberships.php";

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

export function GroupCard({ group, view, pending, error, onMembership }) {
  return (
    <article
      className="card interest-group-card"
      aria-labelledby={`group-${view}-${group.group_id}`}
    >
      <div className="interest-group-card-heading">
        <h2 id={`group-${view}-${group.group_id}`}>
          <a
            className="interest-group-card-link"
            href={`#/interest-group?group_id=${group.group_id}`}
          >
            {group.group_name}
          </a>
        </h2>
        {group.matches_interests && view === "all" && (
          <span className="interest-group-match">Matches your interests</span>
        )}
      </div>
      <div className="interest-group-card-meta">
        <span className="interest-group-topic">{group.interest_name}</span>
        <span className="interest-group-visibility">{group.visibility}</span>
        {(group.visibility === "Public" || group.is_member) &&
          Number.isInteger(group.member_count) && (
            <span>
              {group.member_count}{" "}
              {group.member_count === 1 ? "member" : "members"}
            </span>
          )}
      </div>
      <div className="interest-group-card-actions">
        {group.is_member && (
          <span className="interest-group-joined">Joined</span>
        )}
        {view === "mine" ? (
          <button
            type="button"
            className="interest-group-secondary"
            disabled={pending}
            onClick={() => onMembership(group, "leave")}
          >
            {pending ? "Leaving..." : "Leave Group"}
          </button>
        ) : admissionAction(group) ? (
          <button
            type="button"
            className="interest-group-primary"
            disabled={pending}
            onClick={() => onMembership(group, admissionAction(group))}
          >
            {pending
              ? "Submitting..."
              : admissionAction(group) === "request"
                ? "Request to Join"
                : "Join Group"}
          </button>
        ) : null}
      </div>
      {!group.is_member && group.admission_state === "pending" && (
        <p role="status">Pending admin approval</p>
      )}
      {!group.is_member && group.visibility === "Private" && (
        <p className="interest-group-dialog-hint">{privateAdmissionMessage}</p>
      )}
      {error && (
        <p className="interest-group-action-error" role="alert">
          {error}
        </p>
      )}
    </article>
  );
}

export default function StudentInterestGroups() {
  const [view, setView] = useState("all");
  const [search, setSearch] = useState("");
  const [groups, setGroups] = useState([]);
  const [myGroups, setMyGroups] = useState([]);
  const [loadedSearch, setLoadedSearch] = useState(null);
  const [mineLoaded, setMineLoaded] = useState(false);
  const [csrfToken, setCsrfToken] = useState("");
  const [allLoading, setAllLoading] = useState(true);
  const [mineLoading, setMineLoading] = useState(true);
  const [allError, setAllError] = useState("");
  const [mineError, setMineError] = useState("");
  const [accessError, setAccessError] = useState("");
  const [reloadAll, setReloadAll] = useState(0);
  const [reloadMine, setReloadMine] = useState(0);
  const [pendingIds, setPendingIds] = useState(new Set());
  const pendingRef = useRef(new Set());
  const [actionErrors, setActionErrors] = useState({});
  const [notice, setNotice] = useState("");
  const [dialogOpen, setDialogOpen] = useState(false);
  const [groupName, setGroupName] = useState("");
  const [interestName, setInterestName] = useState("");
  const [visibility, setVisibility] = useState("Public");
  const [formError, setFormError] = useState("");
  const [creating, setCreating] = useState(false);
  const creatingRef = useRef(false);
  const dialogRef = useRef(null);
  const firstFieldRef = useRef(null);
  const triggerRef = useRef(null);
  const myViewRef = useRef(null);

  useEffect(() => {
    const controller = new AbortController();
    const term = search.trim();
    setAllLoading(true);
    setAllError("");
    const timer = window.setTimeout(
      () => {
        const path = term
          ? `${groupsEndpoint}?search=${encodeURIComponent(term)}`
          : groupsEndpoint;
        requestApi(path, { signal: controller.signal })
          .then((data) => {
            if (controller.signal.aborted) return;
            if (
              !Array.isArray(data.groups) ||
              data.groups.some(
                (group) => !validGroupVisibility(group.visibility),
              ) ||
              typeof data.csrfToken !== "string"
            ) {
              throw new Error("The groups response is incomplete.");
            }
            setGroups(data.groups);
            setLoadedSearch(term);
            setCsrfToken(data.csrfToken);
          })
          .catch((error) => {
            if (controller.signal.aborted || error.name === "AbortError")
              return;
            if (isAccessError(error)) setAccessError(error.message);
            setAllError(error.message);
          })
          .finally(() => {
            if (!controller.signal.aborted) setAllLoading(false);
          });
      },
      term ? 300 : 0,
    );
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [search, reloadAll]);

  useEffect(() => {
    const controller = new AbortController();
    setMineLoading(true);
    setMineError("");
    requestApi(membershipsEndpoint, { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        if (
          !Array.isArray(data.groups) ||
          data.groups.some(
            (group) => !validGroupVisibility(group.visibility),
          ) ||
          typeof data.csrfToken !== "string"
        ) {
          throw new Error("The memberships response is incomplete.");
        }
        setMyGroups(data.groups);
        setMineLoaded(true);
        setCsrfToken(data.csrfToken);
      })
      .catch((error) => {
        if (controller.signal.aborted || error.name === "AbortError") return;
        if (isAccessError(error)) setAccessError(error.message);
        setMineError(error.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setMineLoading(false);
      });
    return () => controller.abort();
  }, [reloadMine]);

  function refreshLists() {
    setReloadAll((value) => value + 1);
    setReloadMine((value) => value + 1);
  }

  function openDialog(event) {
    triggerRef.current = event.currentTarget;
    setGroupName("");
    setInterestName("");
    setVisibility("Public");
    setFormError("");
    setDialogOpen(true);
  }

  function closeDialog() {
    if (creatingRef.current) return;
    const trigger = triggerRef.current;
    setDialogOpen(false);
    requestAnimationFrame(() => {
      (trigger?.isConnected ? trigger : myViewRef.current)?.focus();
    });
  }

  useEffect(() => {
    if (!dialogOpen) return;
    const oldOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    firstFieldRef.current?.focus();
    const onKeyDown = (event) => {
      if (event.key === "Escape") {
        event.preventDefault();
        if (!creatingRef.current) closeDialog();
      } else if (event.key === "Tab") {
        const focusable = [
          ...dialogRef.current.querySelectorAll(
            "input, select, button:not([disabled])",
          ),
        ];
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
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
  }, [dialogOpen]);

  async function createGroup(event) {
    event.preventDefault();
    if (creatingRef.current) return;
    const name = groupName.trim();
    const interest = interestName.trim();
    if (!name || !interest) {
      setFormError("Enter a group name and an interest or topic.");
      return;
    }
    if ([...name].length > 150 || [...interest].length > 100) {
      setFormError(
        "Group name must be 150 characters or fewer and topic 100 characters or fewer.",
      );
      return;
    }
    if (!validGroupVisibility(visibility)) {
      setFormError("Visibility must be Public or Private.");
      return;
    }
    setCreating(true);
    creatingRef.current = true;
    setFormError("");
    try {
      const result = await requestApi(groupsEndpoint, {
        method: "POST",
        json: { group_name: name, interest_name: interest, visibility },
        headers: { "X-CSRF-Token": csrfToken },
      });
      if (
        !result.group?.is_member ||
        !result.group.group_id ||
        result.group.visibility !== visibility
      ) {
        throw new Error("The created group response is incomplete.");
      }
      setMyGroups((current) => [
        result.group,
        ...current.filter((group) => group.group_id !== result.group.group_id),
      ]);
      setMineLoaded(true);
      setView("mine");
      setNotice(
        `Created ${result.group.group_name}. You have joined the group.`,
      );
      setDialogOpen(false);
      const trigger = triggerRef.current;
      requestAnimationFrame(() => {
        (trigger?.isConnected ? trigger : myViewRef.current)?.focus();
      });
      refreshLists();
    } catch (error) {
      if (isAccessError(error)) setAccessError(error.message);
      if (isCsrfError(error)) refreshLists();
      setFormError(
        isCsrfError(error)
          ? "Groups and your session token are reloading. Please try again once loading finishes."
          : error.message,
      );
    } finally {
      creatingRef.current = false;
      setCreating(false);
    }
  }

  async function changeMembership(group, action) {
    if (
      pendingRef.current.has(group.group_id) ||
      (action !== "leave" && action !== admissionAction(group))
    )
      return;
    pendingRef.current.add(group.group_id);
    setPendingIds(new Set(pendingRef.current));
    setActionErrors((current) => ({ ...current, [group.group_id]: "" }));
    setNotice("");
    try {
      const result = await requestApi(membershipsEndpoint, {
        method: "POST",
        json: { action, group_id: group.group_id },
        headers: { "X-CSRF-Token": csrfToken },
      });
      const saved = confirmedAdmission(result, group.group_id, action);
      setGroups((current) =>
        current.map((item) =>
          item.group_id === saved.group_id ? saved : item,
        ),
      );
      if (action === "leave")
        setMyGroups((current) =>
          current.filter((item) => item.group_id !== saved.group_id),
        );
      setNotice(
        action === "request"
          ? "Membership request saved. Pending admin approval."
          : action === "join"
            ? `Joined ${saved.group_name}.`
            : `Left ${saved.group_name}.`,
      );
      refreshLists();
    } catch (error) {
      if (isAccessError(error)) setAccessError(error.message);
      refreshLists();
      setActionErrors((current) => ({
        ...current,
        [group.group_id]: isCsrfError(error)
          ? "Groups and your session token are reloading. Please try again once loading finishes."
          : error.message,
      }));
    } finally {
      pendingRef.current.delete(group.group_id);
      setPendingIds(new Set(pendingRef.current));
    }
  }

  const shownGroups = view === "all" ? groups : myGroups;
  const loading = view === "all" ? allLoading : mineLoading;
  const loadError = view === "all" ? allError : mineError;
  const blockingLoading =
    view === "all"
      ? loadedSearch !== search.trim()
      : mineLoading && !mineLoaded;

  return (
    <>
      <StudentHeader active="interest-groups" />
      <main id="main-content" tabIndex={-1} className="interest-groups-page">
        <header className="interest-groups-intro">
          <div>
            <p className="interest-groups-eyebrow">Find your community</p>
            <h1>Interest Groups</h1>
            <p>
              Connect with students who share your academic and career
              interests. Discover communities, join groups, or create your own.
            </p>
          </div>
          <button
            type="button"
            className="interest-group-primary interest-group-create"
            onClick={openDialog}
            disabled={!csrfToken || Boolean(accessError)}
          >
            Create Group
          </button>
        </header>

        {accessError ? (
          <section className="card interest-groups-message" role="alert">
            <p>{accessError}</p>
            <a href="#/login">Log in with a student account</a>
          </section>
        ) : (
          <section aria-label="Interest groups">
            <div className="interest-groups-controls">
              <div
                className="interest-groups-views"
                role="group"
                aria-label="Group view"
              >
                <button
                  type="button"
                  aria-pressed={view === "all"}
                  onClick={() => setView("all")}
                >
                  All Groups
                </button>
                <button
                  type="button"
                  ref={myViewRef}
                  aria-pressed={view === "mine"}
                  onClick={() => setView("mine")}
                >
                  My Groups
                </button>
              </div>
              {view === "all" && (
                <label className="interest-groups-search">
                  <span>Search groups</span>
                  <ValidatedInput
                    type="search"
                    value={search}
                    maxLength={150}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Search groups by name or interest..."
                  />
                </label>
              )}
            </div>
            {notice && (
              <p className="interest-groups-notice" role="status">
                {notice}
              </p>
            )}
            {loading && !blockingLoading && !loadError && (
              <p className="interest-groups-count" role="status">
                Updating groups...
              </p>
            )}
            {!blockingLoading && !loadError && (
              <p className="interest-groups-count" aria-live="polite">
                {view === "all"
                  ? `Showing ${groups.length} ${groups.length === 1 ? "group" : "groups"}`
                  : `${myGroups.length} joined ${myGroups.length === 1 ? "group" : "groups"}`}
              </p>
            )}
            {loadError ? (
              <div className="card interest-groups-message" role="alert">
                <p>{loadError}</p>
                <button
                  type="button"
                  className="interest-group-secondary"
                  onClick={() =>
                    view === "all"
                      ? setReloadAll((value) => value + 1)
                      : setReloadMine((value) => value + 1)
                  }
                >
                  Try again
                </button>
              </div>
            ) : blockingLoading ? (
              <div className="card interest-groups-message" role="status">
                {view === "all"
                  ? "Loading groups..."
                  : "Loading your groups..."}
              </div>
            ) : shownGroups.length === 0 ? (
              <div className="card interest-groups-message" role="status">
                <p>
                  {view === "mine"
                    ? "You haven't joined any groups yet."
                    : search.trim()
                      ? "No groups match your search."
                      : "No interest groups yet. Create the first group!"}
                </p>
                {view === "mine" ? (
                  <button
                    type="button"
                    className="interest-group-secondary"
                    onClick={() => setView("all")}
                  >
                    Explore Groups
                  </button>
                ) : search.trim() ? (
                  <button
                    type="button"
                    className="interest-group-secondary"
                    onClick={() => setSearch("")}
                  >
                    Clear Search
                  </button>
                ) : (
                  <button
                    type="button"
                    className="interest-group-secondary"
                    onClick={openDialog}
                  >
                    Create Group
                  </button>
                )}
              </div>
            ) : (
              <div className="interest-groups-grid">
                {shownGroups.map((group) => (
                  <GroupCard
                    key={group.group_id}
                    group={group}
                    view={view}
                    pending={pendingIds.has(group.group_id)}
                    error={actionErrors[group.group_id]}
                    onMembership={changeMembership}
                  />
                ))}
              </div>
            )}
            {view === "all" &&
              search.trim() &&
              shownGroups.length > 0 &&
              !blockingLoading &&
              !loadError && (
                <button
                  type="button"
                  className="interest-groups-clear"
                  onClick={() => setSearch("")}
                >
                  Clear Search
                </button>
              )}
          </section>
        )}
      </main>

      {dialogOpen && (
        <div className="interest-group-dialog-backdrop">
          <form
            ref={dialogRef}
            className="interest-group-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="interest-group-dialog-title"
            aria-describedby="interest-group-dialog-description"
            onSubmit={createGroup}
          >
            <h2 id="interest-group-dialog-title">Create a Group</h2>
            <p id="interest-group-dialog-description">
              Start a community around a shared interest.
            </p>
            <label htmlFor="interest-group-name">Group Name</label>
            <ValidatedInput
              ref={firstFieldRef}
              id="interest-group-name"
              name="group_name"
              required
              maxLength={150}
              value={groupName}
              onChange={(event) => setGroupName(event.target.value)}
              placeholder="e.g. Data Science Study Group"
            />
            <label htmlFor="interest-group-topic">Interest / Topic</label>
            <ValidatedInput
              id="interest-group-topic"
              name="interest_name"
              required
              maxLength={100}
              value={interestName}
              onChange={(event) => setInterestName(event.target.value)}
              placeholder="e.g. Data & analytics"
            />
            <label htmlFor="interest-group-visibility">Visibility</label>
            <select
              id="interest-group-visibility"
              name="visibility"
              value={visibility}
              disabled={creating}
              onChange={(event) => setVisibility(event.target.value)}
            >
              <option value="Public">Public</option>
              <option value="Private">Private</option>
            </select>
            <p className="interest-group-dialog-hint">
              Public groups allow immediate joining. Private groups require
              admin approval before content access.
            </p>
            <p className="interest-group-dialog-hint">
              You'll automatically join the group you create.
            </p>
            {formError && (
              <p className="interest-group-form-error" role="alert">
                {formError}
              </p>
            )}
            <div className="interest-group-dialog-actions">
              <button
                type="button"
                className="interest-group-secondary"
                onClick={closeDialog}
                disabled={creating}
              >
                Cancel
              </button>
              <button
                type="submit"
                className="interest-group-primary"
                disabled={creating}
              >
                {creating ? "Creating..." : "Create Group"}
              </button>
            </div>
          </form>
        </div>
      )}
    </>
  );
}
