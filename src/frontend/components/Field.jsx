import { ValidatedInput } from "./ValidatedField.jsx";
import React from "react";

export default function Field({
  label,
  name,
  value,
  onChange,
  error,
  required = false,
  children,
  ...props
}) {
  const id = `field-${name}`;
  const attributes = {
    id,
    name,
    value,
    onChange,
    required,
    "aria-invalid": error ? true : undefined,
    "aria-describedby": error ? `${id}-error` : undefined,
    ...props,
  };
  return (
    <div className="field">
      <label htmlFor={id}>
        {label}
        {required && <span className="required"> *</span>}
      </label>
      {children ? (
        <select {...attributes}>{children}</select>
      ) : (
        <ValidatedInput {...attributes} />
      )}
      {error && (
        <p id={`${id}-error`} className="field-error">
          {error}
        </p>
      )}
    </div>
  );
}
