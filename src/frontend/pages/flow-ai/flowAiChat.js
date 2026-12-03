// Card #152: talks to the Flow AI endpoint. The request function is passed in
// so this module has no browser dependencies and can be tested on its own.
const endpoint = "controllers/flow-ai/chat.php";

// Card #278: the backend uses at most the last 6 earlier messages (card #277).
export const flowAiHistoryLimit = 6;

// Earlier answered questions as {role, content}, oldest first. The greeting,
// errors and questions that never got an answer are left out.
export function flowAiHistory(messages) {
  const history = [];
  messages.forEach((message, index) => {
    const reply = messages[index + 1];
    if (message.role === "user" && reply?.role === "assistant") {
      history.push(
        { role: "user", content: message.text },
        { role: "assistant", content: reply.text },
      );
    }
  });
  return history.slice(-flowAiHistoryLimit);
}

export function friendlyFlowAiError(error) {
  if (error?.status === 401)
    return "Please log in as a student to use Flow AI.";
  return (
    error?.message || "Flow AI could not answer right now. Please try again."
  );
}

export function createFlowAiClient(request) {
  let token = null;

  async function loadToken(signal) {
    const data = await request(endpoint, { signal });
    if (typeof data.csrfToken !== "string") {
      throw new Error("Flow AI could not start. Please reload the page.");
    }
    token = data.csrfToken;
    return token;
  }

  async function ask(question, signal, history = []) {
    if (token === null) await loadToken(signal);
    const fields = { question };
    if (history.length) fields.history = JSON.stringify(history);
    const send = () =>
      request(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": token },
        fields,
        signal,
      });
    let data;
    try {
      data = await send();
    } catch (error) {
      // An expired session token is refreshed once; every other error is shown.
      if (error?.status !== 403 || !/reload/i.test(error.message ?? "")) {
        throw error;
      }
      await loadToken(signal);
      data = await send();
    }
    if (typeof data.answer !== "string" || data.answer.trim() === "") {
      throw new Error("Flow AI sent an empty answer. Please try again.");
    }
    return data.answer;
  }

  return { loadToken, ask };
}
