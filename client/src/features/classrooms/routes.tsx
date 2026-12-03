import { Navigate, type RouteObject } from "react-router-dom";
import { useAuthStore } from "@/shared/stores/useAuthStore";
import { getAuthenticatedRoleKind } from "@/shared/utils/role";
import PermissionRoute from "@/features/authorization/components/PermissionRoute";
import { lazyRoutePage } from "@/app/routing/lazyRoutePage";

const CourseElement = lazyRoutePage(
  () => import("@/features/classrooms/pages/CourseElement")
);
const CourseGroupPage = lazyRoutePage(() =>
  import("@/features/classrooms/pages/CourseGroupPage").then(
    ({ CourseGroupPage }) => ({ default: CourseGroupPage })
  )
);
const CourseGroupStudentPage = lazyRoutePage(() =>
  import("@/features/classrooms/pages/CourseGroupStudentPage").then(
    ({ CourseGroupStudentPage }) => ({ default: CourseGroupStudentPage })
  )
);
const CoursePage = lazyRoutePage(() =>
  import("@/features/classrooms/pages/CoursePage").then(({ CoursePage }) => ({
    default: CoursePage,
  }))
);
const NotificationPage = lazyRoutePage(() =>
  import("@/features/classrooms/pages/NotificationPage").then(
    ({ NotificationPage }) => ({ default: NotificationPage })
  )
);

function CourseGroupIndexRoute() {
  const { user, role } = useAuthStore();
  const roleKind = getAuthenticatedRoleKind(user, role);

  if (roleKind === "TEACHER" || roleKind === "STUDENT") {
    return <Navigate to="/courses" replace />;
  }

  return (
    <PermissionRoute functionName="hoc_phan">
      <CourseGroupPage />
    </PermissionRoute>
  );
}

export const classroomRoutes: RouteObject[] = [
  {
    path: "courses",
    element: <PermissionRoute functionName="hoc_phan" />,
    children: [
      { index: true, element: <CoursePage /> },
      { path: ":id", element: <CourseElement /> },
    ],
  },
  {
    path: "course-group",
    children: [
      { index: true, element: <CourseGroupIndexRoute /> },
      {
        path: ":courseId/groups/:groupId/students",
        element: (
          <PermissionRoute functionName="hoc_phan">
            <CourseGroupStudentPage />
          </PermissionRoute>
        ),
      },
    ],
  },
  {
    path: "notifications",
    element: <PermissionRoute functionName="thong_bao" />,
    children: [{ index: true, element: <NotificationPage /> }],
  },
];
