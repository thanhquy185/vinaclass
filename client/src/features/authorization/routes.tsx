import { Navigate, type RouteObject } from "react-router-dom";
import PermissionRoute from "@/features/authorization/components/PermissionRoute";
import { lazyRoutePage } from "@/app/routing/lazyRoutePage";

const PermissionGroupPage = lazyRoutePage(() =>
  import("@/features/authorization/pages/PermissionGroupPage").then(
    ({ PermissionGroupPage }) => ({ default: PermissionGroupPage })
  )
);

export const authorizationRoutes: RouteObject[] = [
  {
    path: "permission-groups",
    element: <PermissionRoute functionName="nhom_quyen" />,
    children: [{ index: true, element: <PermissionGroupPage /> }],
  },
  {
    path: "permission-matrix",
    element: <Navigate to="/permission-groups" replace />,
  },
];
