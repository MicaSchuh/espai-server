/**
 * This software was created with xprs. 
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.model;

import jakarta.persistence.Entity;
import java.util.Comparator;

/**
 * Model class for presenter
 */
@Entity
public class Presenter extends AbstractPresenter {

  private static final long serialVersionUID = 1L;
  
  public static final Comparator<Presenter> DEFAULT_ORDER = new Comparator<>() {
    @Override
    public int compare(Presenter o1, Presenter o2) {
      return String.CASE_INSENSITIVE_ORDER.compare(
              o1.getSurname() + o1.getGivenName(),
              o2.getSurname() + o2.getGivenName());
    }
  };
  
}