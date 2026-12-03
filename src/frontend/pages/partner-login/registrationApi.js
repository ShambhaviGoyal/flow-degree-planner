import { requestApi } from "../../lib/api.js";

export async function partnerRegistrationRequest(json) {
  const path = "controllers/partner-auth/register.php";
  const { csrfToken } = await requestApi(path);
  return requestApi(path, {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken },
    json,
  });
}
