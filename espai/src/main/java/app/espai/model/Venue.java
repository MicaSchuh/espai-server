/**
 * This software was created with xprs. 
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.model;

import jakarta.persistence.Entity;
import java.util.Comparator;
import java.util.Objects;

/**
 * Model class for venue
 */
@Entity
public class Venue extends AbstractVenue {

  private static final long serialVersionUID = 1L;
  
  @Override
  public boolean equals(Object o) {
    return o != null && o instanceof Venue v && Objects.equals(v.getId(), getId());
  }

  @Override
  public int hashCode() {
    int hash = 7;
    hash = 41 * hash + Objects.hashCode(this.getId());
    hash = 41 * hash + Objects.hashCode(this.getName());
    hash = 41 * hash + Objects.hashCode(this.getCity());
    return hash;
  }
  
  public static final Comparator<Venue> DEFAULT_ORDER = new Comparator<>() {
    @Override
    public int compare(Venue o1, Venue o2) {
      if (o1 == null) {
        return 1;
      }

      if (o2 == null) {
        return -1;
      }
      return String.CASE_INSENSITIVE_ORDER.compare(
              o1.getCity() + o1.getName(), 
              o2.getCity() + o2.getName());
    }
  };
  
}