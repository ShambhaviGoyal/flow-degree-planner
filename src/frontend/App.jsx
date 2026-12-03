import { createFlowAiStore } from "./pages/flow-ai/flowAiStore.js";
import { FlowAiContext } from "./pages/flow-ai/FlowAiChat.jsx";
import FlowAiWidget from "./pages/flow-ai/FlowAiWidget.jsx";
import React, { useEffect, useState } from "react";
import { requestApi, logoutStorageKey } from "./lib/api.js";
import {
  publicRoutes,
  protectedRouteRoles,
  routeAccess,
  routeNameOf,
  sessionFailureAction,
} from "./lib/routeAccess.js";
import StudentRegistration from "./pages/student-registration/StudentRegistration.jsx";
import Login from "./pages/login/Login.jsx";
import AdvisorRegister from "./pages/advisor-registration/AdvisorRegister.jsx";
import StudentDashboard from "./pages/student-dashboard/StudentDashboard.jsx";
import StudentTranscript from "./pages/student-transcript/StudentTranscript.jsx";
import transcriptCss from "./pages/student-transcript/student-transcript.css?inline";
import GpaCalculator from "./pages/gpa-calculator/GpaCalculator.jsx";
import gpaCalculatorCss from "./pages/gpa-calculator/gpa-calculator.css?inline";
import StudentProfile from "./pages/student-profile/StudentProfile.jsx";
import ForgotPassword from "./pages/password-recovery/ForgotPassword.jsx";
import ResetPassword from "./pages/password-recovery/ResetPassword.jsx";
import DatabaseStatus from "./pages/database-status/DatabaseStatus.jsx";
import Home from "./pages/home/Home.jsx";
import ManageCourses from "./pages/manage-courses/ManageCourses.jsx";
import StudentCourseCatalog from "./pages/student-courses/StudentCourseCatalog.jsx";
import StudentInterestGroups from "./pages/student-interest-groups/StudentInterestGroups.jsx";
import StudentInterestGroup from "./pages/student-interest-groups/StudentInterestGroup.jsx";
import registerCss from "./pages/student-registration/student-registration.css?inline";
import loginCss from "./pages/login/login.css?inline";
import advisorRegisterCss from "./pages/advisor-registration/AdvisorRegister.css?inline";
import dashboardCss from "./pages/student-dashboard/student-home.css?inline";
import profileCss from "./pages/student-profile/student-profile.css?inline";
import forgotCss from "./pages/password-recovery/forgot-password.css?inline";
import resetCss from "./pages/password-recovery/reset-password.css?inline";
import statusCss from "./pages/database-status/database-status.css?inline";
import homeCss from "./pages/home/home.css?inline";
import coursesCss from "./pages/manage-courses/manage-courses.css?inline";
import studentCatalogCss from "./pages/student-courses/student-catalog.css?inline";
import FlowAI from "./pages/flow-ai/FlowAI.jsx";
import Notifications from "./pages/notifications/Notifications.jsx";
import notificationsCss from "./pages/notifications/notifications.css?inline";
import Planner from "./pages/planner/Planner.jsx";
import plannerCss from "./pages/planner/planner.css?inline";
import flowAiCss from "./pages/flow-ai/flow-ai.css?inline";
import Faq from "./pages/faq/Faq.jsx";
import faqCss from "./pages/faq/faq.css?inline";
import interestGroupsCss from "./pages/student-interest-groups/student-interest-groups.css?inline";
import DegreePrograms from "./pages/degree-programs/DegreePrograms.jsx";
import degreeCss from "./pages/degree-programs/degree-programs.css?inline";
import AdvisorGrades from "./pages/advisor-grades/AdvisorGrades.jsx";
import AdvisorDashboard from "./pages/advisor-dashboard/AdvisorDashboard.jsx";
import AdvisorStudentFlowsheet from "./pages/advisor-dashboard/AdvisorStudentFlowsheet.jsx";
import advisorDashboardCss from "./pages/advisor-dashboard/advisor-dashboard.css?inline";
import AdvisorProfile from "./pages/advisor-profile/AdvisorProfile.jsx";
import availabilityCss from "./pages/advisor-profile/advisor-profile.css?inline";
import StudentAppointments from "./pages/student-appointments/StudentAppointments.jsx";
import appointmentsCss from "./pages/student-appointments/student-appointments.css?inline";
import StudentFlowsheet from "./pages/student-flowsheet/StudentFlowsheet.jsx";
import flowsheetCss from "./pages/student-flowsheet/student-flowsheet.css?inline";
import MeetingRecords from "./pages/meeting-records/MeetingRecords.jsx";
import meetingRecordsCss from "./pages/meeting-records/meeting-records.css?inline";
const StudentMeetingSummary = () => <MeetingRecords role="student" />;
const StudentMeetingNotes = () => (
  <MeetingRecords role="student" view="notes" />
);
import DegreePlan from "./pages/degree-plan/DegreePlan.jsx";
import planCss from "./pages/degree-plan/degree-plan.css?inline";
const CreateDegreeProgram = () => <DegreePrograms mode="create" />;
const EditDegreeProgram = () => <DegreePrograms mode="edit" />;
import Curriculum from "./pages/curriculum/Curriculum.jsx";
import curriculumCss from "./pages/curriculum/curriculum.css?inline";
export const pages = {
  curriculum: {
    Component: Curriculum,
    css: curriculumCss,
    title: "Curriculum viewer",
  },
  "degree-plan": {
    Component: DegreePlan,
    css: dashboardCss + studentCatalogCss + planCss,
    title: "Degree plan",
  },
  "student-meeting-summary": {
    Component: StudentMeetingSummary,
    css: coursesCss + meetingRecordsCss,
    title: "Meeting summary",
  },
  "student-meeting-notes": {
    Component: StudentMeetingNotes,
    css: coursesCss + meetingRecordsCss,
    title: "My private meeting notes",
  },
  "advisor-profile": {
    Component: AdvisorProfile,
    css: coursesCss + availabilityCss,
    title: "Advisor availability",
  },
  "student-appointments": {
    Component: StudentAppointments,
    css: coursesCss + availabilityCss + appointmentsCss,
    title: "Meet with an Advisor",
  },
  "advisor-grades": {
    Component: AdvisorGrades,
    css: dashboardCss + gpaCalculatorCss,
    title: "Student Grades",
  },
  "advisor-dashboard": {
    Component: AdvisorDashboard,
    css: coursesCss + advisorDashboardCss,
    title: "Advisor dashboard",
  },
  "advisor-student-flowsheet": {
    Component: AdvisorStudentFlowsheet,
    css: coursesCss + advisorDashboardCss,
    title: "Student flowsheet",
  },
  "degree-programs": {
    Component: DegreePrograms,
    css: coursesCss + degreeCss,
    title: "Degree programs",
  },
  "create-degree-program": {
    Component: CreateDegreeProgram,
    css: coursesCss + degreeCss,
    title: "Create a degree program",
  },
  "edit-degree-program": {
    Component: EditDegreeProgram,
    css: coursesCss + degreeCss,
    title: "Edit degree program",
  },
  home: { Component: Home, css: homeCss, title: "Plan your degree" },
  faq: { Component: Faq, css: faqCss, title: "FAQ" },
  register: {
    Component: StudentRegistration,
    css: registerCss,
    title: "Create your student profile",
  },
  login: { Component: Login, css: loginCss, title: "Log in" },
  ...(import.meta.env.VITE_PARTNER_SCHOOLS !== "0" && {
    "school-login": { Component: () => <Login partner />, css: loginCss, title: "School login" },
    "school-register": { Component: () => <StudentRegistration partner />, css: registerCss, title: "School registration" },
    "school-advisor-register": { Component: () => <AdvisorRegister partner />, css: advisorRegisterCss, title: "School advisor registration" },
  }),
  "advisor-register": {
    Component: AdvisorRegister,
    css: advisorRegisterCss,
    title: "Register as Advisor",
  },
  dashboard: {
    Component: StudentDashboard,
    css: dashboardCss,
    title: "Student dashboard",
  },
  flowsheet: {
    Component: StudentFlowsheet,
    css: dashboardCss + flowsheetCss + curriculumCss,
    title: "Student flowsheet",
  },
  notifications: {
    Component: Notifications,
    css: coursesCss + notificationsCss,
    title: "Notifications",
  },
  planner: {
    Component: Planner,
    css: coursesCss + plannerCss,
    title: "Planner",
  },
  "flow-ai": {
    Component: FlowAI,
    css: dashboardCss + flowAiCss,
    title: "Flow AI",
  },
  "student-courses": {
    Component: StudentCourseCatalog,
    css: dashboardCss + studentCatalogCss + planCss,
    title: "Course Catalog",
  },
  "student-transcript": {
    Component: StudentTranscript,
    css: dashboardCss + transcriptCss,
    title: "Unofficial Transcript",
  },
  "gpa-calculator": {
    Component: GpaCalculator,
    css: dashboardCss + gpaCalculatorCss,
    title: "GPA Calculator",
  },
  "interest-groups": {
    Component: StudentInterestGroups,
    css: dashboardCss + interestGroupsCss,
    title: "Interest Groups",
  },
  "interest-group": {
    Component: StudentInterestGroup,
    css: dashboardCss + interestGroupsCss,
    title: "Interest Group",
  },
  profile: {
    Component: StudentProfile,
    css: profileCss,
    title: "Student profile",
  },
  "forgot-password": {
    Component: ForgotPassword,
    css: forgotCss,
    title: "Forgot password",
  },
  "reset-password": {
    Component: ResetPassword,
    css: resetCss,
    title: "Reset password",
  },
  courses: {
    Component: ManageCourses,
    css: coursesCss,
    title: "Manage courses",
  },
  "database-status": {
    Component: DatabaseStatus,
    css: statusCss,
    title: "Database status",
  },
};
// Feature routes are registered once here; separate task branches add separate modules.
const featureRoutes = import.meta.glob("./pages/*/meeting-routes.jsx", {
  eager: true,
});
for (const module of Object.values(featureRoutes))
  Object.assign(pages, module.default);
const getRoute = () => window.location.hash.replace(/^#\/?/, "") || "home";
export default function App() {
  const [flowAi] = useState(() => createFlowAiStore(requestApi));
  const [route, setRoute] = useState(getRoute);
  const [routeVersion, setRouteVersion] = useState(0);
  const [auth, setAuth] = useState({ routeVersion: -1, status: "checking" });
  const [retry, setRetry] = useState(0);
  useEffect(() => () => flowAi.clear(), [flowAi]);
  useEffect(() => {
    const changed = () => {
      setRoute(getRoute());
      setRouteVersion((value) => value + 1);
    };
    window.addEventListener("hashchange", changed);
    return () => window.removeEventListener("hashchange", changed);
  }, []);
  const routeName = routeNameOf(route);
  const page = pages[routeName];
  useEffect(() => {
    if (publicRoutes.has(routeName)) return;
    const controller = new AbortController();
    requestApi("controllers/auth/session.php", { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        flowAi.setIdentity(
          data.user.role === "student" ? data.user.email : null,
        );
        setAuth({ routeVersion, status: "ready", role: data.user.role });
      })
      .catch((error) => {
        const action = sessionFailureAction(error);
        if (action === "redirect-home") {
          flowAi.clear();
          window.location.hash = "/home";
        }
        if (action === "show-error")
          setAuth((current) =>
            current.routeVersion === routeVersion && current.status === "ready"
              ? current
              : { routeVersion, status: "error" },
          );
      });
    return () => controller.abort();
  }, [route, routeName, page, routeVersion, retry]);
  useEffect(() => {
    if (!page) return;
    document.title = page.title + " | Flow";
    window.scrollTo(0, 0);
  }, [page]);
  useEffect(() => {
    const expired = () => {
      flowAi.clear();
      if (!publicRoutes.has(routeName)) window.location.hash = "/home";
    };
    const recheck = () => {
      // Recheck in the background so switching tabs or using a photo picker
      // does not unmount an open editor and discard its unsaved draft.
      if (!publicRoutes.has(routeName)) setRetry((value) => value + 1);
    };
    const visible = () => {
      if (document.visibilityState === "visible") recheck();
    };
    const storage = (event) => {
      if (event.key === logoutStorageKey) expired();
    };
    window.addEventListener("flow:session-expired", expired);
    window.addEventListener("focus", recheck);
    window.addEventListener("storage", storage);
    document.addEventListener("visibilitychange", visible);
    return () => {
      window.removeEventListener("flow:session-expired", expired);
      window.removeEventListener("focus", recheck);
      window.removeEventListener("storage", storage);
      document.removeEventListener("visibilitychange", visible);
    };
  }, [routeName]);
  const access = !page
    ? auth.routeVersion !== routeVersion || auth.status === "checking"
      ? "checking"
      : auth.status === "error"
        ? "error"
        : "allowed"
    : routeAccess(routeName, auth, routeVersion);
  if (access !== "public") {
    if (access === "checking")
      return <main role="status">Checking your session…</main>;
    if (access === "error")
      return (
        <main role="alert">
          We could not check your session.{" "}
          <button
            onClick={() => {
              setAuth({ routeVersion, status: "checking" });
              setRetry((value) => value + 1);
            }}
          >
            Try again
          </button>
        </main>
      );
    if (access === "denied")
      return (
        <main role="alert">
          This page is not available for your account.{" "}
          <a href="#/home">Go to homepage</a>
        </main>
      );
  }
  if (!page)
    return (
      <main>
        <h1>Page not found</h1>
        <a href="#/home">Go to homepage</a>
      </main>
    );
  const Component = page.Component;
  return (
    <>
      <style>{page.css}</style>
      <FlowAiContext.Provider value={flowAi}>
        <Component key={route} />
        {access === "allowed" &&
          auth.role === "student" &&
          routeName !== "flow-ai" && <FlowAiWidget />}
      </FlowAiContext.Provider>
    </>
  );
}
