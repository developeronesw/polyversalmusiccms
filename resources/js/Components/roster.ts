export type Roster = {
  visible: number
  draft: number
  monthly: number
  releases: Record<number, number>
  media: Record<number, number>
  cases: Record<
    number,
    { id: number; status: string; required: string[]; received: string[] }
  > | null
}
