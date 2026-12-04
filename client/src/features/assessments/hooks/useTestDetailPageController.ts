import { useParams } from "react-router-dom";
import { useExamDetail } from "@/features/assessments/hooks/useExamQueries";
import { useTestDetailActions } from "@/features/assessments/hooks/useTestDetailActions";
import { useExamDraftStore } from "@/features/assessments/stores/useExamDraftStore";
import { useFunctionActions } from "@/features/authorization/hooks/useFunctionActions";
import { useAuthStore } from "@/shared/stores/useAuthStore";
import { getAuthenticatedRoleKind } from "@/shared/utils/role";

export function useTestDetailPageController() {
  const { id } = useParams();
  const examId = Number(id);
  const storedExam = useExamDraftStore((state) => state.testData);
  const { user, role } = useAuthStore();
  const roleKind = getAuthenticatedRoleKind(user, role);
  const permission = useFunctionActions("de_thi");
  const examQuery = useExamDetail(examId);

  // Reuse persisted data only when it belongs to the requested route.
  const displayData =
    examQuery.exam ?? (storedExam?.id === examId ? storedExam : undefined);
  const actions = useTestDetailActions(displayData);
  const canManage =
    roleKind === "ADMIN" ||
    (roleKind === "TEACHER" && displayData?.creatorId === user?.id) ||
    roleKind === "CUSTOM";

  return {
    examQuery,
    displayData,
    actions,
    canEdit:
      canManage && (roleKind === "ADMIN" || permission.hasAction("update")),
    canDelete:
      canManage && (roleKind === "ADMIN" || permission.hasAction("delete")),
  };
}
