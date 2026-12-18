/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Classes/Class.java to edit this template
 */
package app.espai;

import jakarta.annotation.Resource;
import jakarta.servlet.Filter;
import jakarta.servlet.FilterChain;
import jakarta.servlet.ServletException;
import jakarta.servlet.ServletRequest;
import jakarta.servlet.ServletResponse;
import jakarta.servlet.annotation.WebFilter;
import jakarta.servlet.http.HttpServletRequest;
import jakarta.transaction.Status;
import jakarta.transaction.TransactionSynchronizationRegistry;
import jakarta.transaction.UserTransaction;
import java.io.IOException;
import java.util.logging.Level;
import java.util.logging.Logger;

/**
 *
 * @author rborowski
 */
@WebFilter("/*")
public class TxLeakDetectorFilter implements Filter {

  @Resource
  private TransactionSynchronizationRegistry tsr;

  @Resource
  private UserTransaction utx;

  @Override
  public void doFilter(ServletRequest req, ServletResponse res, FilterChain chain)
          throws IOException, ServletException {

    Logger log = Logger.getLogger(TxLeakDetectorFilter.class.getName());

    String uri = ((HttpServletRequest) req).getMethod() + " "
            + ((HttpServletRequest) req).getRequestURI();

    if (tsr.getTransactionStatus() != Status.STATUS_NO_TRANSACTION) {
      log.severe("TX already active at START of " + uri);
    }
    try {
      chain.doFilter(req, res);
    } finally {
      int status = tsr.getTransactionStatus();
      if (status != Status.STATUS_NO_TRANSACTION) {
        log.severe("TX LEAKED by " + uri + " status=" + status);
        try {
          utx.rollback();
        } catch (Exception e) {
          log.log(Level.SEVERE, "rollback failed", e);
        }
      }
    }
  }
}
