import React from "react";
import { formatMeetupTime } from "./meetupTime.js";
export default function MeetupSchedule({ startsAt, endsAt }) {
  return (
    <time className="event-schedule" dateTime={startsAt}>
      {formatMeetupTime(startsAt, endsAt)}
    </time>
  );
}
