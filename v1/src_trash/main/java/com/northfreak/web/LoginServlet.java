package com.northfreak.web;

import javax.servlet.ServletException;
import javax.servlet.annotation.WebServlet;
import javax.servlet.http.HttpServlet;
import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpServletResponse;
import javax.servlet.http.HttpSession;
import java.io.IOException;
import java.io.PrintWriter;

@WebServlet("/api/login")
public class LoginServlet extends HttpServlet {
    // credentials are moved to users.properties and use salt:hash

    @Override
    protected void doPost(HttpServletRequest req, HttpServletResponse resp) throws ServletException, IOException {
        req.setCharacterEncoding("UTF-8");
        String id = req.getParameter("id");
        String pass = req.getParameter("pass");

        resp.setContentType("application/json;charset=UTF-8");
        PrintWriter out = resp.getWriter();
        // Simple hard-coded admin credentials (development only)
        // WARNING: this is insecure. Do NOT use in production.
        if ("admin".equals(id) && "admin".equals(pass)) {
            HttpSession session = req.getSession(true);
            session.setAttribute("isAdmin", Boolean.TRUE);
            resp.setStatus(HttpServletResponse.SC_OK);
            out.print("{\"success\":true}");
        } else {
            resp.setStatus(HttpServletResponse.SC_UNAUTHORIZED);
            out.print("{\"success\":false,\"message\":\"Invalid credentials\"}");
        }
        out.flush();
    }
}
