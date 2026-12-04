import { isValidStatisticsDateRange } from "@/features/admin/utils/statisticsPeriod";
import { describe, expect, it } from "vitest";

describe("statistics date range validation", () => {
  it("accepts an inclusive range across months and a leap day", () => {
    expect(isValidStatisticsDateRange("2026-12-31", "2027-01-01")).toBe(true);
    expect(isValidStatisticsDateRange("2028-02-29", "2028-02-29")).toBe(true);
    expect(isValidStatisticsDateRange("2020-01-01", "2030-01-01")).toBe(true);
    expect(isValidStatisticsDateRange("2028-02-29", "2038-02-28")).toBe(true);
  });

  it("rejects invalid dates, reversed dates, and ranges over the limit", () => {
    expect(isValidStatisticsDateRange("2026-02-30", "2026-03-01")).toBe(false);
    expect(isValidStatisticsDateRange("2027-01-01", "2026-12-31")).toBe(false);
    expect(isValidStatisticsDateRange("2020-01-01", "2031-01-01")).toBe(false);
    expect(isValidStatisticsDateRange("2020-01-01", "2030-01-02")).toBe(false);
    expect(isValidStatisticsDateRange("2028-02-29", "2038-03-01")).toBe(false);
  });
});
