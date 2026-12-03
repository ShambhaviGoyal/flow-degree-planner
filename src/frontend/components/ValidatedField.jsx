import React, { forwardRef, useEffect, useId, useRef, useState } from "react";
import { easternLocalToUtc } from "../pages/student-interest-groups/meetupTime.js";
import { textError } from "../lib/validation.js";

// All controlled inputs retain the attempted value. Validation never truncates a draft.
function field(tag) {
  return forwardRef(function ValidatedField(
    {
      maxLength,
      limit,
      calendarYear = false,
      legacyValue,
      value,
      defaultValue,
      onChange,
      onBlur,
      ...props
    },
    ref,
  ) {
    const id = useId();
    const baseline = useRef(value ?? defaultValue ?? "");
    const [error, setError] = useState("");
    const [searchDraft, setSearchDraft] = useState(null);
    useEffect(() => setSearchDraft(null), [value]);
    const type = props.type ?? "text";
    const key = props.name || props.id || "";
    const password = type === "password" || /password/i.test(key);
    calendarYear =
      calendarYear ||
      Number(props.min) === 1900 ||
      /graduationYear|catalogYear|admission-year/i.test(key);
    const known = {
      firstName: 100,
      lastName: 100,
      preferredName: 100,
      universityId: 50,
      officeNumber: 100,
      availability: 1000,
      department: 150,
      courseCode: 20,
      professor: 100,
      meetingTime: 50,
      location: 100,
      sourceUrl: 1000,
    };
    const text =
      tag === "textarea" ||
      ["text", "search", "email", "url", "tel", "password"].includes(type);
    const cap =
      type === "search"
        ? 150
        : (limit ??
          maxLength ??
          known[key] ??
          (tag === "textarea"
            ? 2000
            : type === "email"
              ? 254
              : type === "url"
                ? 1000
                : password
                  ? 4096
                  : 150));
    const saved = String(legacyValue ?? baseline.current);
    const validate = (next) => {
      if (props.readOnly || props.disabled) return "";
      if (text) {
        const problem = textError(
          next,
          cap,
          props["aria-label"] || "This field",
          password,
        );
        if (problem) return problem;
      }
      if (
        calendarYear &&
        next &&
        next !== saved &&
        (!/^\d{4}(?:[-–]\d{4})?$/.test(next) ||
          next.split(/[-–]/).some((y) => Number(y) < 2016) ||
          (next.split(/[-–]/).length === 2 &&
            Number(next.split(/[-–]/)[1]) < Number(next.split(/[-–]/)[0])))
      )
        return "Enter a calendar year from 2016 onward.";
      if (
        next &&
        next !== saved &&
        ((calendarYear && Number(next) < 2016) ||
          (["date", "month", "datetime-local"].includes(type) &&
            next.slice(0, 4) < "2016"))
      )
        return "Enter a date or year from 2016 onward.";
      if (
        next &&
        next !== saved &&
        type === "datetime-local" &&
        (!easternLocalToUtc(next) ||
          Date.parse(easternLocalToUtc(next)) <= Date.now())
      )
        return "Choose a future date and time.";
      return "";
    };
    const displayedValue =
      type === "search" && value !== undefined && searchDraft !== null
        ? searchDraft
        : value;
    const problem = validate(String(displayedValue ?? defaultValue ?? ""));
    const message = value !== undefined ? problem : error || problem;
    const control = React.createElement(tag, {
      ...props,
      ref,
      value: displayedValue,
      defaultValue,
      ...(calendarYear
        ? {
            min:
              saved && Number(saved) < 2016 && String(value) === saved
                ? Number(saved)
                : Math.max(2016, Number(props.min) || 2016),
          }
        : {}),
      ...(["date", "month"].includes(type)
        ? {
            min:
              saved &&
              String(value) === saved &&
              (saved < "2016" || (props.min && saved < props.min))
                ? saved
                : props.min && props.min > "2016-01-01"
                  ? props.min
                  : type === "month"
                    ? "2016-01"
                    : "2016-01-01",
          }
        : {}),
      "aria-invalid": Boolean(message) || props["aria-invalid"],
      "aria-describedby":
        [props["aria-describedby"], message && `${id}-validation`]
          .filter(Boolean)
          .join(" ") || undefined,
      "data-flow-limit": text ? cap : undefined,
      "data-flow-invalid": message ? "true" : undefined,
      onChange: (event) => {
        const problem = validate(event.target.value);
        setError(problem);
        // Searches apply as-you-type rather than submit: keep invalid drafts out
        // of both local filters and API requests, without shortening the input.
        if (type === "search" && value !== undefined) {
          setSearchDraft(problem ? event.target.value : null);
          if (problem) return;
        }
        onChange?.(event);
      },
      onBlur: (event) => {
        setError(validate(event.target.value));
        onBlur?.(event);
      },
    });
    return (
      <>
        {control}
        {message && (
          <span
            id={`${id}-validation`}
            className="flow-field-error"
            role="alert"
          >
            {message}
          </span>
        )}
      </>
    );
  });
}
export const ValidatedInput = field("input");
export const ValidatedTextarea = field("textarea");

export function rejectInvalidForm(event) {
  const invalid = event.target.querySelector(
    '[data-flow-invalid="true"]:not(:disabled):not([readonly])',
  );
  if (invalid) {
    event.preventDefault();
    event.stopPropagation();
    invalid.focus();
  }
}
