// Card #280: the floating Flow AI panel can be made larger or smaller. It sits in
// the bottom right corner, so it grows when its top left corner moves up and left.
export const minSize = { width: 320, height: 380 };
export const maxWidth = 900;
export const keyStep = 24;
// Same room as the panel's CSS: side margins, and the launcher button plus its gap.
const sideRoom = 32;
const bottomRoom = 150;

export function clampSize(size, viewport) {
  const maxW = Math.max(0, Math.min(maxWidth, viewport.width - sideRoom));
  const maxH = Math.max(0, viewport.height - bottomRoom);
  const minW = Math.min(minSize.width, maxW);
  const minH = Math.min(minSize.height, maxH);
  return {
    width: Math.round(Math.min(maxW, Math.max(minW, size.width))),
    height: Math.round(Math.min(maxH, Math.max(minH, size.height))),
  };
}

// Dragging the top left corner by (dx, dy): up and left is larger.
export function draggedSize(start, dx, dy, viewport) {
  return clampSize(
    { width: start.width - dx, height: start.height - dy },
    viewport,
  );
}

// Arrow keys: left and up make the panel larger, right and down smaller.
export function steppedSize(start, key, viewport) {
  const change = {
    ArrowLeft: [keyStep, 0],
    ArrowRight: [-keyStep, 0],
    ArrowUp: [0, keyStep],
    ArrowDown: [0, -keyStep],
  }[key];
  if (!change) return null;
  return clampSize(
    { width: start.width + change[0], height: start.height + change[1] },
    viewport,
  );
}
