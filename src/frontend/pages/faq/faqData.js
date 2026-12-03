// Every FAQ answer lives here so the page, the search and the tests share one list.
// audience: "student", "advisor" or "all".
export const categories = [
  { id: "getting-started", label: "Getting started" },
  { id: "degree-planning", label: "Degree planning" },
  { id: "advising", label: "Academic advising" },
  { id: "support", label: "Support programs" },
  { id: "advisors", label: "For advisors" },
];

export const audiences = [
  { id: "all", label: "Everyone" },
  { id: "student", label: "Students" },
  { id: "advisor", label: "Advisors" },
];

export const faqs = [
  {
    id: "what-is-flow",
    category: "getting-started",
    audience: "all",
    question: "What is Flow?",
    answer:
      "Flow helps School of Management students plan their degree. It brings your major requirements, course options, prerequisites, and graduation progress into one place, and it connects you with your academic advisor.",
  },
  {
    id: "create-account",
    category: "getting-started",
    audience: "student",
    question: "How do I create a student account?",
    answer:
      "Choose Log in on the homepage, then Sign Up as Student. Fill in your profile, including your major and expected graduation term, and you can start planning right away.",
  },
  {
    id: "forgot-password",
    category: "getting-started",
    audience: "all",
    question: "I forgot my password. What do I do?",
    answer:
      "On the login page choose Forgot password and enter your email. If an account exists, Flow sends a 6-digit code to that inbox (check spam too). Enter the code and pick a new password.",
  },
  {
    id: "who-sees-data",
    category: "getting-started",
    audience: "student",
    question: "Who can see my information?",
    answer:
      "Your flowsheet and degree plan are tied to your account. Your private meeting notes are visible only to you. Flow AI never receives your name, email, or student ID.",
  },
  {
    id: "flowsheet",
    category: "degree-planning",
    audience: "student",
    question: "What is the flowsheet?",
    answer:
      "The flowsheet is a semester-by-semester map of your degree. Drag courses into the term you plan to take them, mark them completed, in progress, or planned, and see which requirements you still need.",
  },
  {
    id: "degree-plan",
    category: "degree-planning",
    audience: "student",
    question: "How is the Degree Plan different from the flowsheet?",
    answer:
      "The Degree Plan lists every requirement in your major and shows which courses satisfy it. The flowsheet is where you place those courses into semesters.",
  },
  {
    id: "prerequisites",
    category: "degree-planning",
    audience: "student",
    question: "How do I know if I have the prerequisites for a course?",
    answer:
      "Flow checks prerequisites when you place a course. If something must come first, or can be taken in the same term, the prerequisite review below the flowsheet tells you. Courses in progress count as met. Always confirm unusual cases with your advisor.",
  },
  {
    id: "find-courses",
    category: "degree-planning",
    audience: "student",
    question: "How do I find courses and see their details?",
    answer:
      "Open Courses in the navigation bar. You can search the catalog and open any course to see its title, credits, description, and when it is usually offered.",
  },
  {
    id: "flow-ai",
    category: "degree-planning",
    audience: "student",
    question: "What can Flow AI do?",
    answer:
      "Flow AI answers questions like 'What should I take next semester?' or 'Which requirements am I missing?' using your own flowsheet, degree plan, and interests. It can make mistakes, so treat it as a starting point and confirm with your advisor.",
  },
  {
    id: "change-major",
    category: "degree-planning",
    audience: "student",
    question: "Can I change my major in Flow?",
    answer:
      "Your major is part of your profile. Talk to your advisor before changing it so they can help you work out how your completed courses count toward the new program.",
  },
  {
    id: "book-advisor",
    category: "advising",
    audience: "student",
    question: "How do I meet with my advisor?",
    answer:
      "Open Meet with an Advisor in the navigation bar. Pick an advisor, choose one of their open times, and book it. You can see and manage your upcoming appointments on the same page.",
  },
  {
    id: "prepare-meeting",
    category: "advising",
    audience: "student",
    question: "How should I prepare for an advising meeting?",
    answer:
      "Update your flowsheet with what you have finished, note the courses you are unsure about, and write down your questions and career goals. Flow AI can help you draft a list of courses to discuss.",
  },
  {
    id: "meeting-notes",
    category: "advising",
    audience: "student",
    question: "Where do I find my meeting summaries and notes?",
    answer:
      "Meeting Notes & Summaries in the navigation bar shows summaries from your advisor. Your own private notes are kept separately and only you can read them.",
  },
  {
    id: "advisor-changes-plan",
    category: "advising",
    audience: "all",
    question: "Does my advisor have to approve my plan?",
    answer:
      "Flow is a planning tool. Your advisor is the person who confirms that your plan meets degree requirements, so bring your plan to your advising meetings.",
  },
  {
    id: "interest-groups",
    category: "support",
    audience: "student",
    question: "What are interest groups?",
    answer:
      "Interest groups connect you with students who share your interests. You can browse groups, join them, see upcoming events, and take part in the discussion.",
  },
  {
    id: "where-to-get-help",
    category: "support",
    audience: "all",
    question: "Where can I get help that Flow cannot give?",
    answer:
      "Flow covers planning and scheduling. For tutoring, financial aid, accessibility services, career services, or official policy questions, contact your advisor or the University at Buffalo office that handles it. Your advisor can point you to the right one.",
  },
  {
    id: "support-program-help",
    category: "support",
    audience: "student",
    question: "I am struggling in a course. What should I do?",
    answer:
      "Talk to your instructor early, then book a meeting with your advisor. Your advisor can help you decide whether to get tutoring, change your course load, or adjust your plan. If a course is failed or dropped, update its status in your flowsheet so your plan stays accurate.",
  },
  {
    id: "report-problem",
    category: "support",
    audience: "all",
    question: "Something in Flow looks wrong. Who do I tell?",
    answer:
      "Tell your advisor or the Flow team. Include the page you were on and what you expected to see.",
  },
  {
    id: "advisor-programs",
    category: "advisors",
    audience: "advisor",
    question: "How do I create or update a degree program?",
    answer:
      "Open Degree Programs from the advisor navigation bar. You can build a program by hand or upload a CSV, review it as a draft, and publish it when it is ready.",
  },
  {
    id: "advisor-courses",
    category: "advisors",
    audience: "advisor",
    question: "How do I add or edit courses?",
    answer:
      "Open Courses. Pick an existing course ID to edit its title, credits, and description, or add a new course. Deleting a course also removes it from students' favorites and degree programs, so check first.",
  },
  {
    id: "advisor-availability",
    category: "advisors",
    audience: "advisor",
    question: "How do students book time with me?",
    answer:
      "Set your open times under Availability & Meetings. Students pick from those times, and the booked meetings appear on the same page where you can add summaries after each one.",
  },
];

const normalize = (text) => text.toLowerCase().replace(/\s+/g, " ").trim();

// Applies the audience tab and the search box. Advisor and student answers
// that apply to everyone (audience "all") always show.
export function filterFaqs(items, { audience = "all", query = "" } = {}) {
  const words = normalize(query).split(" ").filter(Boolean);
  return items.filter((item) => {
    if (
      audience !== "all" &&
      item.audience !== "all" &&
      item.audience !== audience
    )
      return false;
    const text = normalize(item.question + " " + item.answer);
    return words.every((word) => text.includes(word));
  });
}

export function groupByCategory(items) {
  return categories
    .map((category) => ({
      ...category,
      items: items.filter((item) => item.category === category.id),
    }))
    .filter((category) => category.items.length > 0);
}
