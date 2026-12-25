export function generateIdempotencyKey(_prefix?: string): string {
  return crypto.randomUUID();
}
