package app.espai.views;

import app.espai.dao.GuiUsers;
import app.espai.model.GuiUser;
import app.espai.model.User;
import app.espai.views.users.UserPasswordManager;
import jakarta.enterprise.context.RequestScoped;
import jakarta.faces.application.FacesMessage;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.transaction.Transactional;

/**
 *
 * @author rborowski
 */
@Named
@RequestScoped
public class ForgotPasswordView extends BaseView {

  @Inject
  private GuiUsers users;

  @Inject
  private UserPasswordManager userPasswordManager;

  private String username;

  @Transactional
  public void requestPassword() {
    User user = users.getByUsername(username);
    if (user != null && user instanceof GuiUser guiUser) {
      userPasswordManager.resetPassword(guiUser);
    }

    redirect("login.xhtml",
            "Wenn es ein Konto zu dieser E-Mail gibt, erhalten Sie in Kürze einen Link per E-Mail um Ihr Passwort zurücksetzen zu können.",
            "",
            FacesMessage.SEVERITY_INFO);

  }

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the username
   */
  public String getUsername() {
    return username;
  }

  /**
   * @param username the username to set
   */
  public void setUsername(String username) {
    this.username = username;
  }
  //</editor-fold>

}
