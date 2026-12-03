// Catalog notes may contain placement/permission alternatives or incomplete text.
// An existing rule object alone does not establish that its course graph is complete.
export function requisiteReviewMessage(node) {
  if (!node?.ruleKnown || !node.rule) {
    return "Prerequisite information has not been recorded. This does not confirm there are no prerequisites.";
  }
  if (["conditional", "unverified", "placeholder"].includes(node.rule.status)) {
    return node.rule.allOf?.length
      ? "The graph shows recorded course requirements. Additional catalog conditions may apply; review the notes below with an advisor."
      : "Catalog conditions have not been fully mapped to course connections. Review the notes below with an advisor; missing arrows do not confirm there are no prerequisites.";
  }
  return "";
}
