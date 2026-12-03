import AdvisorAccountProfile from "./AdvisorAccountProfile.jsx";
import coursesCss from "../manage-courses/manage-courses.css?inline";
import availabilityCss from "../advisor-profile/advisor-profile.css?inline";
export default {
  "advisor-account": {
    Component: AdvisorAccountProfile,
    css: coursesCss + availabilityCss,
    title: "Advisor profile",
  },
};
