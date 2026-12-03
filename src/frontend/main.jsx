import "./validation.css";
import "./components/file-picker.css";
import "./components/flow-controls.css";
import React from "react";
import { createRoot } from "react-dom/client";
import { rejectInvalidForm } from "./components/ValidatedField.jsx";
import App from "./App.jsx";
createRoot(document.getElementById("root")).render(<div onSubmitCapture={rejectInvalidForm}><App /></div>);
