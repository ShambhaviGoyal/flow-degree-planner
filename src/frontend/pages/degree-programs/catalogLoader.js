export async function loadDegreeCatalog(request, endpoint, signal) {
  let data;
  try {
    data = await request(`${endpoint}?catalog=1`, { signal });
  } catch (error) {
    if (error.name === "AbortError") throw error;
  }
  // Older degree APIs ignore the catalog parameter and return program records.
  if (!Array.isArray(data?.courses))
    data = await request("controllers/courses/list-courses.php", { signal });
  if (!Array.isArray(data?.courses))
    throw new Error(
      "The course catalog could not be loaded. Requirement course lists are unavailable.",
    );
  return data.courses;
}
