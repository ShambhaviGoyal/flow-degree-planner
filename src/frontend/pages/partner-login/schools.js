export const partnerSchools = Object.freeze({
  "buffalo-state": { name: "Buffalo State University", domain: "buffalostate.edu", program: "Mathematics BA" },
  "stony-brook": { name: "Stony Brook University", domain: "stonybrook.edu", program: "Civil Engineering BE" },
  binghamton: { name: "Binghamton University", domain: "binghamton.edu", program: "Biology BS" },
});

export function partnerLoginError(school, email) {
  if (!Object.hasOwn(partnerSchools, school)) return "Choose your school.";
  const normalized = email.trim().toLowerCase();
  const domain = partnerSchools[school].domain;
  if (!/^[^\s@]+@[^\s@]+$/.test(normalized) || normalized.split("@")[1] !== domain) {
    return `Enter your @${domain} email address.`;
  }
  return "";
}
